<?php

namespace Tests\Feature\Simrs;

use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\Bed;
use App\Models\Simrs\MedicationAdministration;
use App\Models\User;
use App\Services\Interop\Hl7LisService;
use App\Services\Simrs\DiagnosticService;
use App\Services\Simrs\InpatientService;
use App\Services\Simrs\PatientRegistrationService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SimrsMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Priority1UxWiringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SimrsMasterSeeder::class]);
    }

    public function test_penunjang_hl7_orm_preview_and_result_entered_verification_rbac(): void
    {
        $admin = User::where('email', 'admin@simrs.local')->firstOrFail();
        $penunjang = $this->makeUserWithSubscription(['email' => 'penunjang.ux@rs.test'], 'penunjang');
        $kasir = $this->makeUserWithSubscription(['email' => 'kasir.ux@rs.test'], 'kasir');

        $reg = app(PatientRegistrationService::class);
        $diag = app(DiagnosticService::class);
        $hl7 = app(Hl7LisService::class);

        $poli = Poliklinik::where('code', 'INT')->firstOrFail();
        $doctor = Doctor::where('poliklinik_id', $poli->id)->firstOrFail();

        $patient = $reg->createOrFindPatient([
            'nik' => '3273010101850011',
            'name' => 'Tn. Bambang Wijaya',
            'birth_date' => '1985-03-15',
            'gender' => 'male',
        ], $admin);

        $visit = $reg->registerVisit([
            'patient_id' => $patient->id,
            'visit_type' => 'RAJAL',
            'poliklinik_id' => $poli->id,
            'doctor_id' => $doctor->id,
        ], $admin);

        $order = $diag->createOrder($visit, [
            'order_type' => 'LAB',
            'test_name' => 'Darah Lengkap Otomatis',
        ], $admin);

        // Role kasir must be forbidden (403)
        $this->actingAs($kasir)
            ->getJson("/simrs/penunjang/orders/{$order->id}/hl7-orm")
            ->assertStatus(403);

        // Role penunjang gets 200 JSON with valid HL7 ORM^O01 payload
        $res = $this->actingAs($penunjang)
            ->getJson("/simrs/penunjang/orders/{$order->id}/hl7-orm");

        $res->assertOk()
            ->assertJsonPath('order_no', $order->order_no)
            ->assertJsonPath('message_type', 'ORM^O01');
        $this->assertStringContainsString('MSH|', (string) $res->json('hl7_payload'));
        $this->assertStringContainsString('ORM^O01', (string) $res->json('hl7_payload'));

        // Simulate HL7 ORU^R01 inbound result (RESULT_ENTERED)
        $hl7->ingestOruR01(implode("\r", [
            'MSH|^~\&|LIS|LAB|SIMRS|RS|20261213190000||ORU^R01|MSG7788|P|2.5.1',
            "PID|1||{$patient->medical_record_no}||Bambang Wijaya||19850315|M",
            "OBR|1|{$order->order_no}|{$order->order_no}|DL^Darah Lengkap",
            'OBX|1|NM|HB^Hemoglobin^LN||13.4|g/dL|12.0-16.0|N|||F',
        ]), $penunjang);

        $order->refresh();
        $this->assertSame('RESULT_ENTERED', $order->status);

        // Penunjang can verify & lock the RESULT_ENTERED order directly
        $this->actingAs($penunjang)
            ->post("/simrs/penunjang/orders/{$order->id}/verify")
            ->assertRedirect();

        $order->refresh();
        $this->assertSame('VERIFIED', $order->status);
        $this->assertSame($penunjang->id, $order->verified_by);
    }

    public function test_break_glass_and_bcma_and_system_health_telemetry_gates(): void
    {
        $dokter = $this->makeUserWithSubscription(['email' => 'dokter.ux@rs.test'], 'dokter');
        $perawat = $this->makeUserWithSubscription(['email' => 'perawat.ux@rs.test'], 'perawat');
        $kasir = $this->makeUserWithSubscription(['email' => 'kasir.ux2@rs.test'], 'kasir');
        $manajemen = $this->makeUserWithSubscription(['email' => 'manajemen.ux@rs.test'], 'manajemen');

        $reg = app(PatientRegistrationService::class);
        $inpatient = app(InpatientService::class);

        $poli = Poliklinik::where('code', 'INT')->firstOrFail();
        $doctor = Doctor::where('poliklinik_id', $poli->id)->firstOrFail();

        $patient = $reg->createOrFindPatient([
            'nik' => '3273010101880022',
            'name' => 'Ny. Lestari Handayani',
            'birth_date' => '1988-09-10',
            'gender' => 'female',
        ], $dokter);

        $visit = $reg->registerVisit([
            'patient_id' => $patient->id,
            'visit_type' => 'RANAP',
            'poliklinik_id' => $poli->id,
            'doctor_id' => $doctor->id,
        ], $dokter);

        // Break-the-Glass: kasir forbidden (403), dokter allowed
        $this->actingAs($kasir)
            ->post('/simrs/privasi-keamanan/break-glass', [
                'patient_id' => $patient->id,
                'visit_id' => $visit->id,
                'emergency_reason' => 'Percobaan akses darurat tidak sah oleh kasir.',
            ])
            ->assertStatus(403);

        $this->actingAs($dokter)
            ->post('/simrs/privasi-keamanan/break-glass', [
                'patient_id' => $patient->id,
                'visit_id' => $visit->id,
                'emergency_reason' => 'Pasien tidak sadar di IGD, perlu cek riwayat alergi segera.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('break_glass_accesses', [
            'user_id' => $dokter->id,
            'patient_id' => $patient->id,
            'visit_id' => $visit->id,
        ]);

        // BCMA booleans persisted via e-MAR endpoint
        $bed = Bed::with('room')->where('status', 'AVAILABLE')->where('is_active', true)->firstOrFail();
        $admission = $inpatient->admit($visit, $bed->id, $bed->room->care_class, $dokter, $doctor->id);

        $this->actingAs($perawat)
            ->post("/simrs/rawat-inap/{$admission->id}/emar", [
                'medicine_name' => 'Ceftriaxone 1 g IV',
                'dose' => '1 g',
                'route' => 'IV',
                'status' => 'GIVEN',
                'notes' => 'Dipindai barcode BCMA',
                'patient_barcode_scanned' => true,
                'medicine_barcode_scanned' => true,
                'verified_five_rights' => true,
            ])
            ->assertRedirect();

        $emar = MedicationAdministration::query()
            ->where('inpatient_admission_id', $admission->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertTrue($emar->patient_barcode_scanned);
        $this->assertTrue($emar->medicine_barcode_scanned);
        $this->assertTrue($emar->verified_five_rights);

        // System health telemetry: dokter forbidden (403), manajemen allowed (200)
        $this->actingAs($dokter)
            ->getJson('/simrs/system-health')
            ->assertStatus(403);

        $this->actingAs($manajemen)
            ->getJson('/simrs/system-health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonStructure([
                'status',
                'version',
                'runtime' => ['php_version', 'db_driver', 'app_env'],
                'audit_chain' => ['verified', 'checked_count'],
                'operations' => [
                    'failed_jobs_count',
                    'sync_failed_count',
                    'overdue_calibrations_count',
                    'pending_tbak_count',
                    'unacknowledged_critical_count',
                ],
            ]);
    }
}
