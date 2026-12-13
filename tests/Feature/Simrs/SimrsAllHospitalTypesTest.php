<?php

namespace Tests\Feature\Simrs;

use App\Models\Doctor;
use App\Models\Simrs\CasemixClaim;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\MedicineBatch;
use App\Models\Simrs\PurchaseOrder;
use App\Models\Simrs\Supplier;
use App\Models\Simrs\Surgery;
use App\Models\Simrs\Tariff;
use App\Models\User;
use App\Services\Simrs\AccountingService;
use App\Services\Simrs\ClinicalAssessmentService;
use App\Services\Simrs\MedicalRecordService;
use App\Services\Simrs\PatientRegistrationService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SimrsMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimrsAllHospitalTypesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SimrsMasterSeeder::class]);
    }

    public function test_ibs_surgery_enforces_who_checklist_and_accrues_billing_and_doctor_fee(): void
    {
        $reg = app(PatientRegistrationService::class);
        $dokter = User::where('email', 'dokter@simrs.local')->firstOrFail();
        $kasir = User::where('email', 'kasir@simrs.local')->firstOrFail();

        $visit = $reg->registerVisit(['name' => 'Pasien Bedah IBS', 'gender' => 'male', 'visit_type' => 'RANAP'], $dokter);
        $tariff = Tariff::where('code', 'IBS-APPENDEKTOMI')->firstOrFail();
        $surgeon = Doctor::where('code', 'DR-BED-01')->firstOrFail();

        $this->actingAs($dokter)->post('/simrs/bedah-kebidanan/surgeries', [
            'visit_id' => $visit->id,
            'operating_room' => 'OK-1',
            'schedule_type' => 'CITO',
            'procedure_name' => 'Apendektomi Darurat',
            'icd9cm_code' => '47.09',
            'surgeon_id' => $surgeon->id,
            'anesthesia_type' => 'GENERAL',
            'tariff_id' => $tariff->id,
        ])->assertRedirect();

        $surgery = Surgery::firstOrFail();

        // Completing without full WHO checklist MUST be rejected
        $this->actingAs($dokter)->post("/simrs/bedah-kebidanan/surgeries/{$surgery->id}/complete", [
            'aldrete_score' => 9,
            'operative_report' => 'Operasi lancar',
        ])->assertSessionHasErrors('error');

        // Complete WHO checklist (Sign-In, Time-Out, Sign-Out)
        $this->actingAs($dokter)->post("/simrs/bedah-kebidanan/surgeries/{$surgery->id}/who-checklist", [
            'sign_in' => true,
            'time_out' => true,
            'sign_out' => true,
        ])->assertRedirect();

        $this->actingAs($dokter)->post("/simrs/bedah-kebidanan/surgeries/{$surgery->id}/complete", [
            'aldrete_score' => 9,
            'operative_report' => 'Apendiks inflamasi berhasil diangkat tanpa komplikasi.',
            'anesthesia_notes' => 'Hemodinamik stabil',
        ])->assertRedirect();

        $this->assertSame('COMPLETED', $surgery->fresh()->status);
        $this->assertDatabaseHas('invoice_items', ['reference_key' => 'IBS-'.$surgery->surgery_no]);
        $this->assertDatabaseHas('medical_service_fees', ['doctor_id' => $surgeon->id, 'source_type' => 'SURGERY']);

        // Kasir forbidden from accessing IBS module (403)
        $this->actingAs($kasir)->get('/simrs/bedah-kebidanan')->assertForbidden();
    }

    public function test_maternity_delivery_creates_newborn_patient_record_and_bills_tariff(): void
    {
        $reg = app(PatientRegistrationService::class);
        $dokter = User::where('email', 'dokter@simrs.local')->firstOrFail();
        $visit = $reg->registerVisit(['name' => 'Ibu Melahirkan', 'gender' => 'female', 'visit_type' => 'RANAP'], $dokter);

        $this->actingAs($dokter)->post('/simrs/bedah-kebidanan/deliveries', [
            'visit_id' => $visit->id,
            'gravida_para_abortus' => 'G2P1A0',
            'gestational_weeks' => 39,
            'delivery_method' => 'SPONTAN',
            'partograph_notes' => 'Pembukaan lengkap pukul 10:00, lahir spontan.',
            'baby_gender' => 'female',
            'baby_weight_grams' => 3200,
            'baby_length_cm' => 50,
            'apgar_1m' => 9,
            'apgar_5m' => 10,
            'register_newborn' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('patients', ['name' => 'By. Ny. Ibu Melahirkan', 'mother_name' => 'Ibu Melahirkan']);
        $this->assertDatabaseHas('maternity_deliveries', ['visit_id' => $visit->id, 'delivery_method' => 'SPONTAN']);
    }

    public function test_ews_scoring_general_consent_casemix_grouper_and_sirs_aplicares(): void
    {
        $reg = app(PatientRegistrationService::class);
        $rme = app(MedicalRecordService::class);
        $assessSvc = app(ClinicalAssessmentService::class);
        $dokter = User::where('email', 'dokter@simrs.local')->firstOrFail();
        $perawat = User::where('email', 'perawat@simrs.local')->firstOrFail();
        $bpjsRole = User::where('email', 'admin@simrs.local')->firstOrFail();

        $bpjs = Insurer::where('code', 'BPJS')->firstOrFail();
        $visit = $reg->registerVisit([
            'name' => 'Pasien Lengkap Tipe B',
            'bpjs_no' => '0001234567899',
            'gender' => 'male',
            'visit_type' => 'RANAP',
            'insurer_id' => $bpjs->id,
            'no_sep' => '0112R0011226V000999',
        ], $bpjsRole);

        // Critical NEWS2 EWS check
        $ews = $assessSvc->calculateNews2Ews([
            'respiratory_rate' => 28,
            'spo2' => 89,
            'supplemental_o2' => true,
            'temperature' => 39.5,
            'bp_systolic' => 85,
            'heart_rate' => 135,
            'avpu' => 'V',
        ]);
        $this->assertSame('CRITICAL', $ews['level']);
        $this->assertGreaterThanOrEqual(15, $ews['score']);

        $this->actingAs($perawat)->post('/simrs/unit-khusus/assessments', [
            'visit_id' => $visit->id,
            'assessment_type' => 'ICU_FLOWSHEET',
            'gcs_score' => 12,
            'fluid_intake_ml' => 1200,
            'fluid_output_ml' => 900,
            'vitals_json' => ['respiratory_rate' => 26, 'spo2' => 90, 'bp_systolic' => 88, 'heart_rate' => 132],
        ])->assertRedirect();
        $this->assertDatabaseHas('clinical_assessments', ['visit_id' => $visit->id, 'ews_level' => 'CRITICAL']);

        // General Consent document updates patient consent flag
        $this->actingAs($perawat)->post('/simrs/unit-khusus/documents', [
            'visit_id' => $visit->id,
            'doc_type' => 'GENERAL_CONSENT',
            'title' => 'General Consent Rawat Inap',
            'signer_name' => 'Pasien Lengkap Tipe B',
        ])->assertRedirect();
        $this->assertTrue((bool) $visit->patient->fresh()->general_consent_signed);

        // Specialty Unit (Hemodialisa) & STARKES Quality Event
        $hdTariff = Tariff::where('code', 'HD-SESI')->firstOrFail();
        $this->actingAs($perawat)->post('/simrs/unit-khusus/records', [
            'visit_id' => $visit->id,
            'unit_type' => 'HEMODIALISA',
            'tariff_id' => $hdTariff->id,
            'service_name' => $hdTariff->name,
        ])->assertRedirect();
        $this->assertDatabaseHas('specialty_unit_records', ['visit_id' => $visit->id, 'unit_type' => 'HEMODIALISA']);

        $this->actingAs($perawat)->post('/simrs/unit-khusus/quality-events', [
            'category' => 'PPI_HAIS',
            'unit' => 'ICU',
            'title' => 'Surveilans Infeksi Kateter Urine',
            'severity' => 'LOW',
            'visit_id' => $visit->id,
            'description' => 'Evaluasi bundle ISK harian',
        ])->assertRedirect();
        $this->assertDatabaseHas('quality_safety_events', ['category' => 'PPI_HAIS', 'unit' => 'ICU']);

        // Lock RME then run Casemix INA-CBGs grouper & verify/submit
        $record = $rme->saveSoap($visit, [
            'subjective' => 'Sesak berat',
            'objective' => 'Ronkhi basah',
            'assessment' => 'Pneumonia',
            'plan' => 'Terapi O2 & Antibiotik IV',
            'primary_icd10' => 'J18.9',
            'secondary_icd10' => ['N18.9'],
        ], $dokter);
        $rme->signAndLock($record, $dokter);

        $this->actingAs($bpjsRole)->post("/simrs/casemix/visits/{$visit->id}/group", [
            'care_type' => 'RANAP',
            'care_class' => 'KELAS_1',
            'primary_icd10' => 'J18.9',
            'secondary_icd10' => ['N18.9'],
        ])->assertRedirect();

        $claim = CasemixClaim::where('visit_id', $visit->id)->firstOrFail();
        $this->assertSame('GROUPED', $claim->status);
        $this->assertGreaterThan(0, (float) $claim->grouper_tariff);

        $this->actingAs($bpjsRole)->post("/simrs/casemix/claims/{$claim->id}/transition", ['action' => 'verify'])->assertRedirect();
        $this->actingAs($bpjsRole)->post("/simrs/casemix/claims/{$claim->id}/transition", ['action' => 'submit'])->assertRedirect();
        $this->assertSame('SUBMITTED', $claim->fresh()->status);

        // SIRS & Aplicares sync
        $manajemen = User::where('email', 'manajemen@simrs.local')->firstOrFail();
        $this->actingAs($manajemen)->get('/simrs/laporan-sirs')->assertOk();
        $this->actingAs($bpjsRole)->post('/simrs/bridging/bpjs/sync-aplicares')->assertRedirect();
        $this->assertDatabaseHas('integration_sync_logs', ['target' => 'BPJS_APLICARES', 'status' => 'success']);
    }

    public function test_pharmacy_multi_warehouse_transfer_and_po_receive_balance_accounting(): void
    {
        $farmasi = User::where('email', 'farmasi@simrs.local')->firstOrFail();
        $accounting = app(AccountingService::class);
        $med = Medicine::where('code', 'OBT-PCT500')->firstOrFail();
        $supplier = Supplier::firstOrFail();

        // Transfer 50 from DEPO_FARMASI to DEPO_IGD (FEFO)
        $this->actingAs($farmasi)->post('/simrs/farmasi/transfer', [
            'medicine_id' => $med->id,
            'from_warehouse' => 'DEPO_FARMASI',
            'to_warehouse' => 'DEPO_IGD',
            'qty' => 50,
            'notes' => 'Stok emergency IGD',
        ])->assertRedirect();

        $this->assertSame(50, MedicineBatch::where('medicine_id', $med->id)->where('warehouse', 'DEPO_IGD')->sum('stock_qty'));

        // Create & Receive PO into GUDANG_UTAMA
        $this->actingAs($farmasi)->post('/simrs/farmasi/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse' => 'GUDANG_UTAMA',
            'items' => [['medicine_id' => $med->id, 'qty' => 200, 'unit_cost' => 350]],
        ])->assertRedirect();

        $po = PurchaseOrder::latest('id')->firstOrFail();
        $this->actingAs($farmasi)->post("/simrs/farmasi/purchase-orders/{$po->id}/receive")->assertRedirect();

        $this->assertSame('RECEIVED', $po->fresh()->status);
        $this->assertSame(200, MedicineBatch::where('medicine_id', $med->id)->where('warehouse', 'GUDANG_UTAMA')->sum('stock_qty'));
        $this->assertTrue($accounting->reports()['balance_sheet']['balanced']);
    }
}
