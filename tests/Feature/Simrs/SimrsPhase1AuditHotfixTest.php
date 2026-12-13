<?php

namespace Tests\Feature\Simrs;

use App\Jobs\SyncSimrsToSatuSehatJob;
use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\Bed;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\InvoiceItem;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\Tariff;
use App\Models\User;
use App\Services\Simrs\BillingService;
use App\Services\Simrs\ClinicalBridgingService;
use App\Services\Simrs\DiagnosticService;
use App\Services\Simrs\InpatientService;
use App\Services\Simrs\MedicalRecordService;
use App\Services\Simrs\PatientRegistrationService;
use App\Services\Simrs\PharmacyService;
use App\Services\Simrs\TteSignatureService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SimrsMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SimrsPhase1AuditHotfixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SimrsMasterSeeder::class]);
    }

    public function test_cancelling_diagnostic_order_credits_open_invoice_item(): void
    {
        $reg = app(PatientRegistrationService::class);
        $diag = app(DiagnosticService::class);
        $dokter = User::where('email', 'dokter@simrs.local')->firstOrFail();
        $pendaftaran = User::where('email', 'pendaftaran@simrs.local')->firstOrFail();

        $visit = $reg->registerVisit(['name' => 'Pasien Batal Lab', 'gender' => 'male', 'visit_type' => 'RAJAL'], $pendaftaran);
        $labTariff = Tariff::where('code', 'LAB-DARAH')->firstOrFail();

        $order = $diag->createOrder($visit, [
            'order_type' => 'LAB',
            'tariff_id' => $labTariff->id,
            'test_name' => $labTariff->name,
        ], $dokter);

        $this->assertTrue(InvoiceItem::where('reference_key', 'DIAG-'.$order->order_no)->exists());
        $totalWithLab = (float) $visit->invoice->fresh()->total_amount;

        $cancelled = $diag->cancelOrder($order, 'Pasien batal pemeriksaan lab', $dokter);
        $this->assertSame('CANCELLED', $cancelled->status);
        $this->assertFalse(InvoiceItem::where('reference_key', 'DIAG-'.$order->order_no)->exists());
        $this->assertLessThan($totalWithLab, (float) $visit->invoice->fresh()->total_amount);
    }

    public function test_satusehat_sync_is_idempotent_and_syncs_diagnostic_procedure_and_composition(): void
    {
        config([
            'services.satusehat.env' => 'DEV',
            'services.satusehat.auth_dev' => 'https://ss-auth.test/oauth2/v1',
            'services.satusehat.fhir_dev' => 'https://ss-fhir.test/fhir-r4/v1',
            'services.satusehat.client_id_dev' => 'cid',
            'services.satusehat.client_secret_dev' => 'csec',
            'services.satusehat.org_id_dev' => 'ORG-1',
        ]);

        Http::fake([
            'https://ss-auth.test/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
            'https://ss-fhir.test/fhir-r4/v1/Patient*' => Http::response(['entry' => [['resource' => ['id' => 'IHS-1']]]], 200),
            'https://ss-fhir.test/fhir-r4/v1/Encounter' => Http::response(['id' => 'ENC-1'], 201),
            'https://ss-fhir.test/fhir-r4/v1/Condition' => Http::response(['id' => 'COND-1'], 201),
            'https://ss-fhir.test/fhir-r4/v1/Observation' => Http::response(['id' => 'OBS-1'], 201),
            'https://ss-fhir.test/fhir-r4/v1/Procedure' => Http::response(['id' => 'PROC-1'], 201),
            'https://ss-fhir.test/fhir-r4/v1/ServiceRequest' => Http::response(['id' => 'SR-1'], 201),
            'https://ss-fhir.test/fhir-r4/v1/DiagnosticReport' => Http::response(['id' => 'DR-1'], 201),
            'https://ss-fhir.test/fhir-r4/v1/MedicationRequest' => Http::response(['id' => 'MREQ-1'], 201),
            'https://ss-fhir.test/fhir-r4/v1/MedicationDispense' => Http::response(['id' => 'MDISP-1'], 201),
            'https://ss-fhir.test/fhir-r4/v1/Composition' => Http::response(['id' => 'COMP-1'], 201),
        ]);

        $reg = app(PatientRegistrationService::class);
        $rme = app(MedicalRecordService::class);
        $diag = app(DiagnosticService::class);
        $rxSvc = app(PharmacyService::class);
        $bridging = app(ClinicalBridgingService::class);

        $dokter = User::where('email', 'dokter@simrs.local')->firstOrFail();
        $penunjang = User::where('email', 'penunjang@simrs.local')->firstOrFail();
        $farmasi = User::where('email', 'farmasi@simrs.local')->firstOrFail();

        $visit = $reg->registerVisit([
            'nik' => '3273010101904444',
            'name' => 'Pasien FHIR Idemp',
            'gender' => 'male',
            'visit_type' => 'RAJAL',
            'poliklinik_id' => Poliklinik::where('code', 'INT')->value('id'),
            'doctor_id' => Doctor::firstOrFail()->id,
        ], $dokter);

        $record = $rme->saveSoap($visit, [
            'subjective' => 'Nyeri dada ringan',
            'objective' => 'TD 130/80',
            'assessment' => 'Observasi kardiovaskular',
            'plan' => 'EKG dan terapi',
            'primary_icd10' => 'I10',
            'procedures_icd9' => ['89.52'],
            'vital_signs' => ['bp_systolic' => 130, 'heart_rate' => 84, 'temperature' => 36.8],
        ], $dokter);
        $rme->signAndLock($record, $dokter);

        $order = $diag->createOrder($visit, ['order_type' => 'LAB', 'test_name' => 'Troponin'], $dokter);
        $diag->submitResult($order, ['result_summary' => 'Negatif'], $penunjang);
        $diag->verifyResult($order, $penunjang);

        $pct = Medicine::where('code', 'OBT-PCT500')->firstOrFail();
        $rx = $rxSvc->createPrescription($visit, [['medicine_id' => $pct->id, 'qty' => 10, 'dosage' => '3x1']], $dokter);
        $rxSvc->dispense($rx, $farmasi);

        $first = $bridging->syncVisitToSatuSehat($visit->fresh(), 'manual', $dokter);
        $this->assertTrue($first['ok']);
        $this->assertSame('COMP-1', $record->fresh()->satusehat_composition_id);
        $this->assertSame('DR-1', $order->fresh()->satusehat_diagnostic_report_id);
        Http::assertSentCount(13);

        // Second sync MUST NOT send duplicate Observation/Procedure/Composition/MedReq/MedDisp
        $second = $bridging->syncVisitToSatuSehat($visit->fresh(), 'manual', $dokter);
        $this->assertTrue($second['ok']);

        Http::assertSentCount(13);
    }

    public function test_satusehat_job_failed_hook_records_integration_sync_log(): void
    {
        $job = new SyncSimrsToSatuSehatJob(999, 'auto');
        $job->failed(new \RuntimeException('SATUSEHAT gateway timeout'));

        $this->assertDatabaseHas('integration_sync_logs', [
            'target' => 'SATUSEHAT',
            'resource_type' => 'VisitOrchestrator',
            'local_reference_id' => 999,
            'status' => 'failed',
        ]);
    }

    public function test_deactivated_staff_and_must_change_password_enforcement(): void
    {
        $admin = User::where('email', 'admin@simrs.local')->firstOrFail();

        $this->actingAs($admin)->post('/simrs/staff', [
            'name' => 'Staf Baru Wajib Sandi',
            'email' => 'wajib.sandi@rs.test',
            'role' => 'pendaftaran',
            'password' => 'TempPass123!',
        ])->assertRedirect();

        $staff = User::where('email', 'wajib.sandi@rs.test')->firstOrFail();
        $this->assertTrue($staff->must_change_password);

        // Web user with must_change_password=true is redirected to /account/password
        $this->actingAs($staff)->get('/simrs/registrasi')->assertRedirect('/account/password');

        // Changing password clears flag and allows access
        $this->actingAs($staff)->post('/account/password', [
            'current_password' => 'TempPass123!',
            'password' => 'NewStrongPass456!',
            'password_confirmation' => 'NewStrongPass456!',
        ])->assertRedirect('/admin');

        $this->assertFalse($staff->fresh()->must_change_password);
        $this->actingAs($staff)->get('/simrs/registrasi')->assertOk();

        // Deactivating staff revokes API token (401), blocks active API user (403), and invalidates web session
        $token = $staff->createToken('api-staff')->plainTextToken;
        $this->actingAs($admin)->post("/simrs/staff/{$staff->id}/toggle-active")->assertRedirect();

        $this->withToken($token)->getJson('/api/v1/simrs/patients')->assertStatus(401);
        $this->flushHeaders();
        $staff->refresh();
        $this->actingAs($staff)->getJson('/api/v1/simrs/patients')->assertStatus(403);
        $this->actingAs($staff)->get('/simrs/registrasi')->assertRedirect('/login');
    }

    public function test_rme_async_lookup_igd_validation_nik_masking_and_tte_verification(): void
    {
        $reg = app(PatientRegistrationService::class);
        $rmeSvc = app(MedicalRecordService::class);
        $tte = app(TteSignatureService::class);
        $dokter = User::where('email', 'dokter@simrs.local')->firstOrFail();
        $pendaftaran = User::where('email', 'pendaftaran@simrs.local')->firstOrFail();

        $rajalVisit = $reg->registerVisit([
            'nik' => '3273010101905555',
            'name' => 'Pasien Rajal Bukan IGD',
            'gender' => 'female',
            'visit_type' => 'RAJAL',
            'poliklinik_id' => Poliklinik::where('code', 'INT')->value('id'),
        ], $pendaftaran);

        // Non-IGD visit rejected by IGD triage update
        $this->actingAs($dokter)->post("/simrs/igd/{$rajalVisit->id}/triage", [
            'triage_level' => 'MERAH',
            'status' => 'OBSERVATION',
        ])->assertSessionHasErrors('error');

        // IGD NIK is masked in Inertia response
        $reg->registerVisit([
            'nik' => '3273010101908888',
            'name' => 'Pasien IGD Privasi',
            'gender' => 'male',
            'visit_type' => 'IGD',
            'triage_level' => 'KUNING',
        ], $pendaftaran);

        $this->actingAs($dokter)->get('/simrs/igd')
            ->assertOk()
            ->assertDontSee('3273010101908888')
            ->assertSee('3273********8888');

        // RME lookup APIs work cleanly
        $this->actingAs($dokter)->getJson('/simrs/lookup/icd?system=ICD-10&q=J06')
            ->assertOk()
            ->assertJsonFragment(['code' => 'J06.9']);

        $this->actingAs($dokter)->getJson('/simrs/lookup/medicines?q=Paracetamol')
            ->assertOk()
            ->assertJsonFragment(['code' => 'OBT-PCT500']);

        // TTE seal verification
        $record = $rmeSvc->saveSoap($rajalVisit, [
            'subjective' => 'Batuk kering',
            'objective' => 'Suhu 37.2',
            'assessment' => 'ISPA',
            'plan' => 'Simtomatik',
            'primary_icd10' => 'J06.9',
        ], $dokter);
        $locked = $rmeSvc->signAndLock($record, $dokter);

        $verify = $tte->verifySignature($locked);
        $this->assertTrue($verify['valid']);
        $this->assertSame('local_pki', $verify['provider']);
    }

    public function test_inpatient_discharge_via_controller_sets_cleaning_and_mark_clean_releases_bed(): void
    {
        $reg = app(PatientRegistrationService::class);
        $inpatient = app(InpatientService::class);
        $billing = app(BillingService::class);
        $pendaftaran = User::where('email', 'pendaftaran@simrs.local')->firstOrFail();
        $kasir = User::where('email', 'kasir@simrs.local')->firstOrFail();

        $bed = Bed::where('code', 'VIP-1A')->firstOrFail();
        $umum = Insurer::where('code', 'UMUM')->firstOrFail();
        $visit = $reg->registerVisit(['name' => 'Pasien Sterilisasi Bed', 'gender' => 'male', 'visit_type' => 'RANAP', 'insurer_id' => $umum->id], $pendaftaran);
        $adm = $inpatient->admit($visit, $bed->id, 'VIP', $pendaftaran);

        $inv = $visit->invoice->fresh();
        $billing->pay($inv, ['amount' => (float) $inv->total_amount, 'method' => 'CASH', 'idempotency_key' => 'CLN-PAY-1'], $kasir);

        $this->actingAs($pendaftaran)->post("/simrs/rawat-inap/{$adm->id}/discharge", [
            'disposition' => 'PULANG',
            'discharge_summary' => 'Membaik dan pulang',
        ])->assertRedirect();

        $this->assertSame('CLEANING', $bed->fresh()->status);

        $this->actingAs($pendaftaran)->post("/simrs/rawat-inap/beds/{$bed->id}/mark-clean")->assertRedirect();
        $this->assertSame('AVAILABLE', $bed->fresh()->status);
    }

    public function test_vclaim_sep_supports_fkrtl_referral_and_reregistration(): void
    {
        $reg = app(PatientRegistrationService::class);
        $bridging = app(ClinicalBridgingService::class);
        $pendaftaran = User::where('email', 'pendaftaran@simrs.local')->firstOrFail();

        $bpjs = Insurer::where('code', 'BPJS')->firstOrFail();
        $visit = $reg->registerVisit([
            'name' => 'Pasien Rujukan Tipe B',
            'bpjs_no' => '0001827364512',
            'gender' => 'male',
            'visit_type' => 'RAJAL',
            'poliklinik_id' => Poliklinik::where('code', 'INT')->value('id'),
            'insurer_id' => $bpjs->id,
        ], $pendaftaran);

        $res = $bridging->issueSepForVisit($visit, [
            'no_kartu' => '0001827364512',
            'asal_rujukan' => '2',
            'ppk_rujukan' => '0112R099',
            'no_rujukan' => '0112R0991226B000011',
            'tujuan_kunj' => '2',
            'assesment_pel' => '5',
        ], $pendaftaran);

        $this->assertTrue($res['ok']);
        $this->assertSame('2', $res['payload_preview']['request']['t_sep']['rujukan']['asalRujukan']);
        $this->assertSame('0112R099', $res['payload_preview']['request']['t_sep']['rujukan']['ppkRujukan']);
    }
}
