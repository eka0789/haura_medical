<?php

namespace Tests\Feature\Simrs;

use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\MedicalEquipment;
use App\Models\Simrs\PatientPortalBooking;
use App\Models\User;
use App\Services\Simrs\DiagnosticService;
use App\Services\Simrs\PatientRegistrationService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SimrsMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase4PortalIpsrsAndInteropTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SimrsMasterSeeder::class]);
    }

    public function test_public_online_booking_creates_encrypted_booking_and_antrean_and_enforces_anti_enumeration(): void
    {
        $this->get('/booking')->assertOk();

        $poli = Poliklinik::where('code', 'INT')->firstOrFail();
        $doctor = Doctor::where('poliklinik_id', $poli->id)->firstOrFail();
        $today = now()->toDateString();

        $res = $this->postJson('/booking', [
            'patient_name' => 'Siti Aminah',
            'nik' => '3273010101900012',
            'phone' => '081299988877',
            'birth_date' => '1990-05-12',
            'poliklinik_id' => $poli->id,
            'doctor_id' => $doctor->id,
            'insurer_type' => 'BPJS',
            'bpjs_no' => '0001234567890',
            'booking_date' => $today,
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('booking.status', 'CONFIRMED');

        $bookingCode = $res->json('booking.booking_code');
        $this->assertDatabaseHas('antreans', ['kode_booking' => $bookingCode]);

        $rawBooking = PatientPortalBooking::where('booking_code', $bookingCode)->firstOrFail();
        $this->assertNotEmpty($rawBooking->nik_hash);

        // Duplicate same-day same-poli booking rejected
        $this->postJson('/booking', [
            'patient_name' => 'Siti Aminah',
            'nik' => '3273010101900012',
            'phone' => '081299988877',
            'birth_date' => '1990-05-12',
            'poliklinik_id' => $poli->id,
            'doctor_id' => $doctor->id,
            'insurer_type' => 'BPJS',
            'bpjs_no' => '0001234567890',
            'booking_date' => $today,
        ])->assertStatus(422);

        // Lookup with wrong birth date fails (anti-enumeration)
        $this->postJson('/booking/check', [
            'booking_code' => $bookingCode,
            'birth_date' => '1991-01-01',
        ])->assertStatus(404);

        // Lookup with matching birth date succeeds and masks name
        $this->postJson('/booking/check', [
            'booking_code' => $bookingCode,
            'birth_date' => '1990-05-12',
        ])->assertOk()
            ->assertJsonPath('booking.booking_code', $bookingCode)
            ->assertJsonPath('booking.masked_name', 'S*********h');
    }

    public function test_ipsrs_medical_equipment_registration_calibration_and_rbac(): void
    {
        $penunjang = $this->makeUserWithSubscription(['email' => 'lab.p4@rs.test'], 'penunjang');
        $kasir = $this->makeUserWithSubscription(['email' => 'kasir.p4@rs.test'], 'kasir');

        $this->actingAs($kasir)->get('/simrs/ipsrs-alkes')->assertStatus(403);
        $this->actingAs($penunjang)->get('/simrs/ipsrs-alkes')->assertOk();

        $this->actingAs($penunjang)
            ->post('/simrs/ipsrs-alkes/equipment', [
                'asset_code' => 'ALK-TEST-99',
                'name' => 'Patient Monitor ICU',
                'category' => 'LIFE_SUPPORT',
                'location_unit' => 'ICU Sentral',
                'risk_level' => 'HIGH',
                'next_calibration_due' => now()->addMonths(12)->toDateString(),
            ])
            ->assertRedirect();

        $eq = MedicalEquipment::where('asset_code', 'ALK-TEST-99')->firstOrFail();

        $this->actingAs($penunjang)
            ->post("/simrs/ipsrs-alkes/equipment/{$eq->id}/maintenance", [
                'maintenance_type' => 'CALIBRATION',
                'performed_at' => now()->toDateString(),
                'performed_by' => 'BPF Jakarta',
                'result' => 'PASS',
                'next_due_date' => now()->addYear()->toDateString(),
                'certificate_no' => 'CERT-9901',
            ])
            ->assertRedirect();

        $eq->refresh();
        $this->assertSame('OPERATIONAL', $eq->status);
        $this->assertSame('CERT-9901', $eq->calibration_certificate_no);
    }

    public function test_hl7_v2_lis_ingestion_orm_generation_and_pacs_ssrf_protection(): void
    {
        $admin = User::where('email', 'admin@simrs.local')->firstOrFail();
        $token = $admin->createToken('interop-test')->plainTextToken;

        $reg = app(PatientRegistrationService::class);
        $diag = app(DiagnosticService::class);

        $poli = Poliklinik::where('code', 'INT')->firstOrFail();
        $doctor = Doctor::where('poliklinik_id', $poli->id)->firstOrFail();
        $patient = $reg->createOrFindPatient([
            'nik' => '3273010101790055',
            'name' => 'Tn. Agus Salim',
            'birth_date' => '1979-02-20',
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
            'test_name' => 'Panel Elektrolit',
        ], $admin);

        // Generate HL7 ORM^O01
        $ormRes = $this->withToken($token)->getJson("/api/v1/interop/lis/orders/{$order->id}/hl7-orm");
        $ormRes->assertOk();
        $this->assertStringContainsString('ORM^O01', (string) $ormRes->json('response.hl7_message'));
        $this->assertStringContainsString($order->order_no, (string) $ormRes->json('response.hl7_message'));

        // Ingest HL7 ORU^R01 with critical flag HH
        $hl7Oru = implode("\r", [
            'MSH|^~\&|LIS|LAB|SIMRS|RS|20261213180000||ORU^R01|MSG9001|P|2.5.1',
            "PID|1||{$patient->medical_record_no}||Agus Salim||19790220|M",
            "OBR|1|{$order->order_no}|{$order->order_no}|ELEK^Panel Elektrolit",
            'OBX|1|NM|K^Kalium Serum^LN||6.9|mmol/L|3.5-5.1|HH|||F',
        ]);

        $oruRes = $this->withToken($token)->postJson('/api/v1/interop/lis/hl7-oru', [
            'hl7_message' => $hl7Oru,
        ]);

        $oruRes->assertOk()
            ->assertJsonPath('response.order_no', $order->order_no)
            ->assertJsonPath('response.is_critical', true);

        $order->refresh();
        $this->assertSame('RESULT_ENTERED', $order->status);
        $this->assertTrue($order->is_critical);

        // Disallowed PACS host must be blocked (anti-SSRF 422)
        $this->withToken($token)
            ->postJson("/api/v1/interop/pacs/orders/{$order->id}/study", [
                'dicom_study_uid' => '1.2.840.113619.2.55.3.604688119.868',
                'pacs_viewer_url' => 'http://169.254.169.254/latest/meta-data',
            ])
            ->assertStatus(422);

        // Allowlisted PACS host succeeds
        $this->withToken($token)
            ->postJson("/api/v1/interop/pacs/orders/{$order->id}/study", [
                'dicom_study_uid' => '1.2.840.113619.2.55.3.604688119.868',
                'pacs_viewer_url' => 'https://pacs.rs.local/viewer?study=1.2.840',
            ])
            ->assertOk()
            ->assertJsonPath('response.dicom_study_uid', '1.2.840.113619.2.55.3.604688119.868');
    }
}
