<?php

namespace Tests\Feature\Simrs;

use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\SbarHandover;
use App\Models\Simrs\Tariff;
use App\Models\User;
use App\Services\Simrs\DiagnosticService;
use App\Services\Simrs\MedicalRecordService;
use App\Services\Simrs\PatientRegistrationService;
use App\Services\Simrs\PharmacyService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SimrsMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase1ClinicalPrintAndSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $dokter;

    private User $perawat;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SimrsMasterSeeder::class]);

        $this->dokter = $this->makeUserWithSubscription(['email' => 'dr.p1@rs.test'], 'dokter');
        $this->perawat = $this->makeUserWithSubscription(['email' => 'ns.p1@rs.test'], 'perawat');
        $this->kasir = $this->makeUserWithSubscription(['email' => 'kasir.p1@rs.test'], 'kasir');
    }

    public function test_clinical_print_views_work_log_phi_print_and_public_qr_verify_hides_pii(): void
    {
        $reg = app(PatientRegistrationService::class);
        $rme = app(MedicalRecordService::class);
        $pharmacy = app(PharmacyService::class);
        $diag = app(DiagnosticService::class);

        $poli = Poliklinik::where('code', 'INT')->firstOrFail();
        $doctor = Doctor::where('poliklinik_id', $poli->id)->firstOrFail();
        $umum = Insurer::where('code', 'UMUM')->firstOrFail();

        $patient = $reg->createOrFindPatient([
            'nik' => '3273010101850001',
            'name' => 'Bapak Rahmad Hidayat',
            'birth_date' => '1985-04-12',
            'gender' => 'male',
            'allergies' => ['penicillin'],
        ], $this->dokter);

        $visit = $reg->registerVisit([
            'patient_id' => $patient->id,
            'visit_type' => 'RAJAL',
            'poliklinik_id' => $poli->id,
            'doctor_id' => $doctor->id,
            'insurer_id' => $umum->id,
        ], $this->dokter);

        $record = $rme->saveSoap($visit, [
            'subjective' => 'Batuk kering 4 hari',
            'objective' => 'TD 120/80 mmHg',
            'assessment' => 'ISPA Akut',
            'plan' => 'Terapi simtomatik',
            'primary_icd10' => 'J06.9',
        ], $this->dokter);
        $locked = $rme->signAndLock($record, $this->dokter);

        $pct = Medicine::where('code', 'OBT-PCT500')->firstOrFail();
        $rx = $pharmacy->createPrescription($visit->fresh(), [
            ['medicine_id' => $pct->id, 'qty' => 10, 'dosage' => '3x1'],
        ], $this->dokter);

        $labTariff = Tariff::where('code', 'LAB-DARAH')->firstOrFail();
        $order = $diag->createOrder($visit->fresh(), [
            'order_type' => 'LAB',
            'tariff_id' => $labTariff->id,
            'test_name' => 'Darah Lengkap',
        ], $this->dokter);
        $diag->submitResult($order, [
            'result_summary' => 'Hb 7.2 g/dL (Kritis)',
            'is_critical' => true,
            'result_items' => [['parameter' => 'Hemoglobin', 'value' => '7.2', 'unit' => 'g/dL', 'reference_range' => '13-17', 'flag' => 'LL']],
        ], $this->perawat);

        $this->actingAs($this->dokter)
            ->get("/simrs/print/resume-medis/{$visit->id}")
            ->assertOk()
            ->assertSee('Bapak Rahmad Hidayat')
            ->assertSee('TERVERIFIKASI');

        $this->actingAs($this->dokter)
            ->get("/simrs/print/wristband/{$patient->id}")
            ->assertOk()
            ->assertSee('Bapak Rahmad Hidayat')
            ->assertSee('penicillin');

        $this->actingAs($this->dokter)
            ->get("/simrs/print/pharmacy-labels/{$rx->id}")
            ->assertOk()
            ->assertSee($pct->name);

        $this->actingAs($this->dokter)
            ->get("/simrs/print/diagnostic/{$order->id}")
            ->assertOk()
            ->assertSee('NILAI KRITIS');

        $this->actingAs($this->dokter)
            ->get("/simrs/print/sep/{$visit->id}")
            ->assertOk()
            ->assertSee($visit->visit_no);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'phi.print',
            'user_id' => $this->dokter->id,
        ]);

        // Public verification works without auth & leaks ZERO patient PII
        $verifyRes = $this->get('/verify-document/'.$locked->electronic_signature_hash);
        $verifyRes->assertOk()
            ->assertSee('TERVERIFIKASI')
            ->assertDontSee('Bapak Rahmad Hidayat')
            ->assertDontSee('3273010101850001');

        $this->get('/verify-document/'.str_repeat('a', 64))
            ->assertOk()
            ->assertSee('TIDAK DITEMUKAN');

        // Negative RBAC: kasir cannot print clinical documents
        $this->actingAs($this->kasir)
            ->get("/simrs/print/resume-medis/{$visit->id}")
            ->assertStatus(403);
    }

    public function test_sbar_tbak_separation_of_duties_critical_sla_and_sipnap_export(): void
    {
        $reg = app(PatientRegistrationService::class);
        $diag = app(DiagnosticService::class);

        $poli = Poliklinik::where('code', 'INT')->firstOrFail();
        $doctor = Doctor::where('poliklinik_id', $poli->id)->firstOrFail();
        $patient = $reg->createOrFindPatient([
            'nik' => '3273010101880002',
            'name' => 'Ibu Kartini',
            'birth_date' => '1988-08-17',
            'gender' => 'female',
        ], $this->perawat);

        $visit = $reg->registerVisit([
            'patient_id' => $patient->id,
            'visit_type' => 'RAJAL',
            'poliklinik_id' => $poli->id,
            'doctor_id' => $doctor->id,
        ], $this->perawat);

        // Nurse creates SBAR handover
        $this->actingAs($this->perawat)
            ->post('/simrs/keselamatan-pasien/sbar', [
                'visit_id' => $visit->id,
                'receiver_id' => $this->dokter->id,
                'handover_type' => 'CONSULT_DPJP',
                'situation' => 'Pasien mengeluh nyeri dada mendadak.',
                'background' => 'Riwayat hipertensi tidak terkontrol.',
                'assessment' => 'Suspek angina pektoris.',
                'recommendation' => 'Mohon advis EKG cito dan troponin.',
                'tbak_required' => true,
            ])
            ->assertRedirect();

        $handover = SbarHandover::firstOrFail();
        $this->assertSame('PENDING_TBAK', $handover->status);

        // Sender cannot self-confirm TBaK (Separation of Duties -> 403)
        $this->actingAs($this->perawat)
            ->post("/simrs/keselamatan-pasien/sbar/{$handover->id}/confirm-tbak", [
                'tbak_readback_notes' => 'Dibaca ulang sendiri',
            ])
            ->assertStatus(403);

        // Receiver DPJP confirms TBaK
        $this->actingAs($this->dokter)
            ->post("/simrs/keselamatan-pasien/sbar/{$handover->id}/confirm-tbak", [
                'tbak_readback_notes' => 'Instruksi EKG cito & Troponin T diterima dan dikonfirmasi.',
            ])
            ->assertRedirect();

        $handover->refresh();
        $this->assertSame('CONFIRMED', $handover->status);
        $this->assertSame($this->dokter->id, $handover->tbak_confirmed_by);

        // Critical Value SLA acknowledgement
        $order = $diag->createOrder($visit, [
            'order_type' => 'LAB',
            'test_name' => 'Kalium Serum',
        ], $this->dokter);
        $order->update([
            'status' => 'VERIFIED',
            'is_critical' => true,
            'result_summary' => 'K: 6.8 mmol/L',
            'critical_reported_at' => now()->subMinutes(12),
        ]);

        $this->actingAs($this->dokter)
            ->post("/simrs/keselamatan-pasien/critical/{$order->id}/acknowledge", [
                'notified_to' => $this->dokter->name,
                'create_sbar' => true,
            ])
            ->assertRedirect();

        $order->refresh();
        $this->assertNotNull($order->critical_acknowledged_at);
        $this->assertLessThanOrEqual(30, $order->critical_sla_minutes);

        // SIPNAP Export CSV
        $farmasi = $this->makeUserWithSubscription(['email' => 'apt.p1@rs.test'], 'farmasi');
        $csvRes = $this->actingAs($farmasi)->get('/simrs/farmasi/sipnap-export');
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
        $content = $csvRes->streamedContent();
        $this->assertStringContainsString('Morphine 10 mg/mL Injeksi', $content);

        // Negative RBAC: kasir denied clinical safety & SIPNAP
        $this->actingAs($this->kasir)->get('/simrs/keselamatan-pasien')->assertStatus(403);
        $this->actingAs($this->kasir)->get('/simrs/farmasi/sipnap-export')->assertStatus(403);
    }
}
