<?php

namespace Tests\Feature\Simrs;

use App\Models\Antrean;
use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\Bed;
use App\Models\Simrs\CpptNote;
use App\Models\Simrs\DiagnosticOrder;
use App\Models\Simrs\IcdCode;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\InvoiceItem;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\MedicationAdministration;
use App\Models\Simrs\Patient;
use App\Models\Simrs\Tariff;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Simrs\BillingService;
use App\Services\Simrs\ClinicalBridgingService;
use App\Services\Simrs\InpatientService;
use App\Services\Simrs\MasterImportService;
use App\Services\Simrs\MedicalRecordService;
use App\Services\Simrs\PatientRegistrationService;
use App\Services\Simrs\PharmacyService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SimrsMasterSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SimrsGeneralHospitalModulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SimrsMasterSeeder::class]);
    }

    public function test_pillar1_satusehat_auto_sync_and_vclaim_sep_from_simrs_workflow(): void
    {
        config([
            'satusehat.env' => 'DEV',
            'satusehat.auto_sync' => true,
            'services.satusehat.env' => 'DEV',
            'services.satusehat.auth_dev' => 'https://satusehat-auth.test/oauth2/v1',
            'services.satusehat.fhir_dev' => 'https://satusehat-fhir.test/fhir-r4/v1',
            'services.satusehat.client_id_dev' => 'cid-simrs',
            'services.satusehat.client_secret_dev' => 'csec-simrs',
            'services.satusehat.org_id_dev' => 'ORG-RS-001',
        ]);

        Http::fake([
            'https://satusehat-auth.test/*' => Http::response(['access_token' => 'tok-auto-1', 'expires_in' => 3600], 200),
            'https://satusehat-fhir.test/fhir-r4/v1/Patient*' => Http::response([
                'resourceType' => 'Bundle',
                'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => 'IHS-PAT-999']]],
            ], 200),
            'https://satusehat-fhir.test/fhir-r4/v1/Encounter' => Http::response(['resourceType' => 'Encounter', 'id' => 'FHIR-ENC-999'], 201),
            'https://satusehat-fhir.test/fhir-r4/v1/Condition' => Http::response(['resourceType' => 'Condition', 'id' => 'FHIR-COND-999'], 201),
            'https://satusehat-fhir.test/fhir-r4/v1/Observation' => Http::response(['resourceType' => 'Observation', 'id' => 'FHIR-OBS-999'], 201),
            'https://satusehat-fhir.test/fhir-r4/v1/MedicationRequest' => Http::response(['resourceType' => 'MedicationRequest', 'id' => 'FHIR-MREQ-999'], 201),
            'https://satusehat-fhir.test/fhir-r4/v1/MedicationDispense' => Http::response(['resourceType' => 'MedicationDispense', 'id' => 'FHIR-MDISP-999'], 201),
        ]);

        $regSvc = app(PatientRegistrationService::class);
        $rmeSvc = app(MedicalRecordService::class);
        $rxSvc = app(PharmacyService::class);
        $dokterUser = User::where('email', 'dokter@simrs.local')->firstOrFail();
        $pendaftaranUser = User::where('email', 'pendaftaran@simrs.local')->firstOrFail();
        $farmasiUser = User::where('email', 'farmasi@simrs.local')->firstOrFail();

        $poli = Poliklinik::where('code', 'INT')->firstOrFail();
        $poli->update(['satusehat_location_id' => 'LOC-INT-01']);
        $dokter = Doctor::firstOrFail();
        $dokter->update(['satusehat_practitioner_id' => 'PRACT-DOC-01']);
        $bpjsInsurer = Insurer::where('code', 'BPJS')->firstOrFail();

        $patient = $regSvc->createOrFindPatient([
            'nik' => '3273010101900011',
            'bpjs_no' => '0001827364599',
            'name' => 'Pasien Bridging Auto',
            'gender' => 'male',
            'birth_date' => '1990-01-01',
        ], $pendaftaranUser);

        $visit = $regSvc->registerVisit([
            'patient_id' => $patient->id,
            'visit_type' => 'RAJAL',
            'poliklinik_id' => $poli->id,
            'doctor_id' => $dokter->id,
            'insurer_id' => $bpjsInsurer->id,
        ], $pendaftaranUser);

        // Auto-sync on registerVisit persisted Patient IHS & Encounter ID
        $this->assertSame('IHS-PAT-999', $patient->fresh()->satusehat_patient_id);
        $this->assertSame('FHIR-ENC-999', $visit->fresh()->satusehat_encounter_id);

        // Issue SEP directly from SIMRS (simulation fallback when BPJS creds unconfigured)
        $this->actingAs($pendaftaranUser)
            ->post("/simrs/bridging/visits/{$visit->id}/issue-sep", [
                'no_kartu' => '0001827364599',
                'diag_awal' => 'J06.9',
            ])
            ->assertRedirect();

        $visit->refresh();
        $this->assertNotNull($visit->no_sep);
        $this->assertSame($visit->no_sep, Antrean::where('kode_booking', $visit->visit_no)->value('nomor_sep'));

        // Verify BPJS endpoint via SIMRS controller
        $this->actingAs($pendaftaranUser)
            ->postJson('/simrs/bridging/bpjs/verify-peserta', ['nomor' => '0001827364599', 'tipe' => 1])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('peserta.statusPeserta.keterangan', 'AKTIF');

        // Save SOAP + Sign RME -> triggers Condition & Observation FHIR sync
        $record = $rmeSvc->saveSoap($visit, [
            'subjective' => 'Demam dan batuk 3 hari',
            'objective' => 'TD 120/80, N 84, S 38.1',
            'assessment' => 'ISPA Akut',
            'plan' => 'Paracetamol 3x500mg',
            'primary_icd10' => 'J06.9',
            'primary_icd10_display' => 'Acute upper respiratory infection',
            'vital_signs' => ['bp_systolic' => 120, 'heart_rate' => 84, 'temperature' => 38.1],
        ], $dokterUser);

        $rmeSvc->signAndLock($record, $dokterUser);
        $this->assertSame('FHIR-COND-999', $record->fresh()->satusehat_condition_id);

        // E-Resep & Dispensing -> triggers MedicationRequest & MedicationDispense sync
        $med = Medicine::where('code', 'OBT-PCT500')->firstOrFail();
        $rx = $rxSvc->createPrescription($visit, [
            ['medicine_id' => $med->id, 'qty' => 10, 'dosage' => '3x1 tablet'],
        ], $dokterUser);
        $rxSvc->dispense($rx, $farmasiUser);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/MedicationRequest'));
        Http::assertSent(fn ($req) => str_contains($req->url(), '/MedicationDispense'));
    }

    public function test_pillar1_satusehat_offline_never_blocks_local_registration(): void
    {
        config([
            'satusehat.auto_sync' => true,
            'services.satusehat.env' => 'DEV',
            'services.satusehat.auth_dev' => 'https://satusehat-down.test/oauth2/v1',
            'services.satusehat.fhir_dev' => 'https://satusehat-down.test/fhir-r4/v1',
            'services.satusehat.client_id_dev' => 'cid',
            'services.satusehat.client_secret_dev' => 'csec',
            'services.satusehat.org_id_dev' => 'ORG-DOWN',
        ]);

        Http::fake([
            'https://satusehat-down.test/*' => Http::response(['error' => 'upstream down'], 503),
        ]);

        $regSvc = app(PatientRegistrationService::class);
        $actor = User::where('email', 'pendaftaran@simrs.local')->firstOrFail();
        $patient = $regSvc->createOrFindPatient([
            'nik' => '3273010101900022',
            'name' => 'Pasien Offline Resilient',
            'gender' => 'female',
        ], $actor);

        $visit = $regSvc->registerVisit([
            'patient_id' => $patient->id,
            'visit_type' => 'IGD',
            'triage_level' => 'KUNING',
        ], $actor);

        $this->assertNotNull($visit->id);
        $this->assertNull($visit->fresh()->satusehat_encounter_id);
    }

    public function test_pillar2_penunjang_cppt_emar_and_daily_inpatient_billing(): void
    {
        $regSvc = app(PatientRegistrationService::class);
        $inpatientSvc = app(InpatientService::class);
        $pendaftaran = User::where('email', 'pendaftaran@simrs.local')->firstOrFail();
        $dokter = User::where('email', 'dokter@simrs.local')->firstOrFail();
        $perawat = User::where('email', 'perawat@simrs.local')->firstOrFail();
        $penunjang = User::where('email', 'penunjang@simrs.local')->firstOrFail();
        $kasir = User::where('email', 'kasir@simrs.local')->firstOrFail();

        $patient = $regSvc->createOrFindPatient([
            'nik' => '3273010101900033',
            'name' => 'Pasien Rawat Inap & Lab',
            'gender' => 'male',
        ], $pendaftaran);
        $visit = $regSvc->registerVisit([
            'patient_id' => $patient->id,
            'visit_type' => 'IGD',
            'triage_level' => 'KUNING',
        ], $pendaftaran);

        // 1. Lab/Radiologi order + auto-billing
        $labTariff = Tariff::where('code', 'LAB-DARAH')->firstOrFail();
        $this->actingAs($dokter)->post('/simrs/penunjang/orders', [
            'visit_id' => $visit->id,
            'order_type' => 'LAB',
            'priority' => 'STAT',
            'tariff_id' => $labTariff->id,
            'test_name' => $labTariff->name,
            'clinical_notes' => 'Suspek anemia berat',
        ])->assertRedirect();

        $order = DiagnosticOrder::where('visit_id', $visit->id)->firstOrFail();
        $this->assertSame('ORDERED', $order->status);
        $this->assertTrue(
            InvoiceItem::where('reference_key', 'DIAG-'.$order->order_no)->exists()
        );

        // Dokter cannot submit/verify lab results; Analis Penunjang can
        $this->actingAs($dokter)->post("/simrs/penunjang/orders/{$order->id}/result", [
            'result_summary' => 'Attempted unauthorized',
        ])->assertStatus(403);

        $this->actingAs($penunjang)->post("/simrs/penunjang/orders/{$order->id}/result", [
            'result_summary' => 'Hb sangat rendah, transfusi cito disarankan',
            'result_items' => [
                ['parameter' => 'Hemoglobin', 'value' => '5.8', 'unit' => 'g/dL', 'reference_range' => '13.0 - 17.0', 'flag' => 'CRITICAL'],
            ],
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame('COMPLETED', $order->status);
        $this->assertTrue($order->is_critical);

        $this->actingAs($penunjang)->post("/simrs/penunjang/orders/{$order->id}/verify")->assertRedirect();
        $this->assertSame('VERIFIED', $order->fresh()->status);

        // Verified results cannot be altered
        $this->actingAs($penunjang)->post("/simrs/penunjang/orders/{$order->id}/result", [
            'result_summary' => 'Tampered',
        ])->assertSessionHasErrors('error');

        // 2. Inpatient Admission + CPPT Multi-Profesi + e-MAR
        $bed = Bed::where('status', 'AVAILABLE')->firstOrFail();
        $adm = $inpatientSvc->admit($visit, $bed->id, $bed->room->care_class, $pendaftaran);

        // Kasir forbidden from writing CPPT / e-MAR
        $this->actingAs($kasir)->post("/simrs/rawat-inap/{$adm->id}/cppt", [
            'profession' => 'PERAWAT',
            'assessment' => 'Unauth',
            'plan' => 'Unauth',
        ])->assertStatus(403);

        $this->actingAs($perawat)->post("/simrs/rawat-inap/{$adm->id}/cppt", [
            'profession' => 'PERAWAT',
            'subjective' => 'Pasien tampak lemas',
            'objective' => 'TD 100/70, N 102',
            'assessment' => 'Risiko syok hipovolemik',
            'plan' => 'Pasang IV line & monitor ketat',
            'instruction' => 'Lapor DPJP segera',
        ])->assertRedirect();

        $cppt = CpptNote::where('inpatient_admission_id', $adm->id)->firstOrFail();
        $this->assertSame('PERAWAT', $cppt->profession);

        // Append-only RME immutability
        $deleteBlocked = false;
        try {
            $cppt->delete();
        } catch (DomainException) {
            $deleteBlocked = true;
        }
        $this->assertTrue($deleteBlocked, 'CPPT note must not be deletable (append-only RME).');

        // DPJP verification
        $this->actingAs($dokter)->post("/simrs/rawat-inap/cppt/{$cppt->id}/verify")->assertRedirect();
        $this->assertSame($dokter->id, $cppt->fresh()->verified_by_dpjp_id);

        // e-MAR recording
        $this->actingAs($perawat)->post("/simrs/rawat-inap/{$adm->id}/emar", [
            'medicine_name' => 'Ceftriaxone 1 g IV',
            'dose' => '1 g',
            'route' => 'IV',
            'status' => 'GIVEN',
            'notes' => 'Tidak ada reaksi alergi',
        ])->assertRedirect();
        $this->assertSame(1, MedicationAdministration::where('inpatient_admission_id', $adm->id)->count());

        // 3. Daily Room Billing Idempotency for Day 2
        $tomorrow = now()->addDay();
        $this->artisan('simrs:bill-inpatient-daily', ['--date' => $tomorrow->toDateString()])
            ->assertExitCode(0);

        $day2Ref = 'ROOM-DAY-'.$adm->id.'-'.$tomorrow->format('Ymd');
        $this->assertSame(1, InvoiceItem::where('reference_key', $day2Ref)->count());

        // Running twice for the same date MUST NOT double-bill
        $resSecond = $inpatientSvc->billDailyRoomCharges($tomorrow, $pendaftaran);
        $this->assertSame(0, $resSecond['billed_count']);
        $this->assertSame(1, InvoiceItem::where('reference_key', $day2Ref)->count());
    }

    public function test_pillar3_uu_pdp_encryption_staff_management_and_master_bulk_import(): void
    {
        // 1. UU PDP Encryption & Blind Index Lookup
        $regSvc = app(PatientRegistrationService::class);
        $rmeSvc = app(MedicalRecordService::class);
        $pendaftaran = User::where('email', 'pendaftaran@simrs.local')->firstOrFail();
        $dokter = User::where('email', 'dokter@simrs.local')->firstOrFail();
        $admin = User::where('email', 'admin@simrs.local')->firstOrFail();

        $plainNik = '3273010101907777';
        $plainBpjs = '0009998887776';
        $plainPhone = '081299887766';
        $plainAddr = 'Jl. Kesehatan Raya No. 88 Jakarta';

        $patient = $regSvc->createOrFindPatient([
            'nik' => $plainNik,
            'bpjs_no' => $plainBpjs,
            'name' => 'Pasien Privasi PDP',
            'gender' => 'female',
            'phone' => $plainPhone,
            'address' => $plainAddr,
        ], $pendaftaran);

        // Verify raw database columns are encrypted (ciphertext, never plaintext)
        $rawPatient = DB::table('patients')->where('id', $patient->id)->first();
        $this->assertNotSame($plainNik, $rawPatient->nik);
        $this->assertNotSame($plainBpjs, $rawPatient->bpjs_no);
        $this->assertNotSame($plainPhone, $rawPatient->phone);
        $this->assertNotSame($plainAddr, $rawPatient->address);
        $this->assertSame(64, strlen((string) $rawPatient->nik_hash));
        $this->assertSame(64, strlen((string) $rawPatient->bpjs_hash));

        // Verify Eloquent decrypts transparently and blind index deduplicates & searches
        $this->assertSame($plainNik, $patient->fresh()->nik);
        $samePatient = $regSvc->createOrFindPatient(['nik' => $plainNik, 'name' => 'Duplicate Check'], $pendaftaran);
        $this->assertSame($patient->id, $samePatient->id);

        $this->actingAs($pendaftaran)
            ->get("/simrs/registrasi?q={$plainNik}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('patients', 1)->where('patients.0.id', $patient->id));

        // Verify RME subjective/objective encrypted at rest
        $visit = $regSvc->registerVisit(['patient_id' => $patient->id, 'visit_type' => 'RAJAL'], $pendaftaran);
        $record = $rmeSvc->saveSoap($visit, [
            'subjective' => 'Rahasia keluhan klinis pasien HIV/mental',
            'objective' => 'Kesadaran compos mentis',
            'assessment' => 'Obs klinis',
            'plan' => 'Konseling',
            'primary_icd10' => 'Z00.0',
        ], $dokter);

        $rawRme = DB::table('medical_records')->where('id', $record->id)->first();
        $this->assertNotSame('Rahasia keluhan klinis pasien HIV/mental', $rawRme->subjective);
        $this->assertSame('Z00.0', $rawRme->primary_icd10);
        $this->assertSame('Rahasia keluhan klinis pasien HIV/mental', $record->fresh()->subjective);

        // 2. Staff Management CRUD & Active Status Enforcement
        $this->actingAs($dokter)->get('/simrs/staff')->assertStatus(403);

        $this->actingAs($admin)->post('/simrs/staff', [
            'name' => 'dr. Rina Wijaya, Sp.PD',
            'email' => 'rina.wijaya@rs-test.id',
            'employee_id' => 'NIP-9988',
            'unit' => 'Poli Penyakit Dalam',
            'role' => 'dokter',
            'password' => 'SecretPass123!',
        ])->assertRedirect();

        $staff = User::where('email', 'rina.wijaya@rs-test.id')->firstOrFail();
        $token = $staff->createToken('test-token')->plainTextToken;

        $this->actingAs($admin)->post("/simrs/staff/{$staff->id}/toggle-active")->assertRedirect();
        $this->assertFalse((bool) $staff->fresh()->is_active);
        $this->assertSame(0, $staff->tokens()->count());

        // Deactivated staff cannot log in (ensure we test as guest first)
        auth()->logout();
        $this->post('/login', [
            'email' => 'rina.wijaya@rs-test.id',
            'password' => 'SecretPass123!',
        ])->assertSessionHasErrors('email');

        // Also confirm deactivated Sanctum token check & re-auth as admin for master import below
        $this->actingAs($admin);

        // 3. Master Data Bulk Import (CSV ICD-10 & JSON KFA)
        $csvContent = "code,description,description_id\nG40.9,Epilepsy unspecified,Epilepsi\nL50.9,Urticaria unspecified,Urtikaria";
        $csvFile = UploadedFile::fake()->createWithContent('icd10.csv', $csvContent);

        $this->actingAs($admin)->post('/simrs/master-data/import', [
            'type' => 'icd10',
            'file' => $csvFile,
        ])->assertRedirect();

        $this->assertTrue(IcdCode::where('system', 'ICD-10')->where('code', 'G40.9')->exists());

        $importer = app(MasterImportService::class);
        $kfaResult = $importer->import('kfa', json_encode([
            [
                'code' => 'OBT-AZT500',
                'kfa_code' => '93009999',
                'name' => 'Azithromycin 500 mg Kaplet',
                'unit' => 'KAPLET',
                'cost_price' => 4000,
                'sell_price' => 9500,
                'min_stock' => 30,
                'allergen_tags' => ['macrolide'],
            ],
        ]), 'json', $admin);

        $this->assertSame(1, $kfaResult['imported']);
        $this->assertSame('93009999', Medicine::where('code', 'OBT-AZT500')->value('kfa_code'));
    }
}
