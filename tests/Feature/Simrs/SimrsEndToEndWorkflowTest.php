<?php

namespace Tests\Feature\Simrs;

use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\Bed;
use App\Models\Simrs\FiscalPeriod;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\MedicineBatch;
use App\Models\User;
use App\Services\Simrs\AccountingService;
use App\Services\Simrs\BillingService;
use App\Services\Simrs\InpatientService;
use App\Services\Simrs\MedicalRecordService;
use App\Services\Simrs\PatientRegistrationService;
use App\Services\Simrs\PharmacyService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SimrsMasterSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimrsEndToEndWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $dokter;

    private User $farmasi;

    private User $kasir;

    private User $akuntansi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SimrsMasterSeeder::class]);

        $this->admin = User::where('email', 'admin@simrs.local')->firstOrFail();
        $this->dokter = $this->makeUserWithSubscription(['email' => 'dr@rs.test'], 'dokter');
        $this->farmasi = $this->makeUserWithSubscription(['email' => 'apt@rs.test'], 'farmasi');
        $this->kasir = $this->makeUserWithSubscription(['email' => 'kasir.e2e@rs.test'], 'kasir');
        $this->akuntansi = $this->makeUserWithSubscription(['email' => 'acc.e2e@rs.test'], 'akuntansi');
    }

    public function test_outpatient_general_end_to_end_clinical_pharmacy_billing_accounting_flow(): void
    {
        $reg = app(PatientRegistrationService::class);
        $rme = app(MedicalRecordService::class);
        $pharmacy = app(PharmacyService::class);
        $billing = app(BillingService::class);
        $accounting = app(AccountingService::class);

        $poli = Poliklinik::where('code', 'INT')->firstOrFail();
        $doctor = Doctor::where('poliklinik_id', $poli->id)->firstOrFail();
        $umum = Insurer::where('code', 'UMUM')->firstOrFail();

        // 1. Register patient (with penicillin allergy) & outpatient visit
        $patient = $reg->createOrFindPatient([
            'nik' => '3273010101901111',
            'name' => 'Siti Aminah',
            'birth_date' => '1990-05-10',
            'gender' => 'female',
            'allergies' => ['penicillin'],
        ], $this->admin);

        $visit = $reg->registerVisit([
            'patient_id' => $patient->id,
            'visit_type' => 'RAJAL',
            'poliklinik_id' => $poli->id,
            'doctor_id' => $doctor->id,
            'insurer_id' => $umum->id,
        ], $this->admin);

        $this->assertNotNull($visit->queue_no);
        $this->assertDatabaseHas('antreans', ['kode_booking' => $visit->visit_no]);

        // Duplicate same-day same-poli RAJAL registration is rejected
        try {
            $reg->registerVisit([
                'patient_id' => $patient->id,
                'visit_type' => 'RAJAL',
                'poliklinik_id' => $poli->id,
                'doctor_id' => $doctor->id,
            ], $this->admin);
            $this->fail('Duplicate same-day RAJAL visit should be rejected.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('kunjungan aktif', $e->getMessage());
        }

        // 2. Doctor fills SOAP + procedure tariff -> auto charges invoice once (no double charge)
        $record = $rme->saveSoap($visit, [
            'subjective' => 'Demam tinggi dan sakit tenggorokan',
            'objective' => 'TD 120/80, Suhu 38.5C',
            'assessment' => 'ISPA Akut',
            'plan' => 'Paracetamol & observasi',
            'primary_icd10' => 'J06.9',
            'tariff_codes' => ['ACT-EKG'],
        ], $this->dokter);

        // Save again should NOT duplicate DOC / TRF invoice items
        $rme->saveSoap($visit->fresh(), [
            'subjective' => 'Demam tinggi dan sakit tenggorokan 3 hari',
            'objective' => 'TD 120/80, Suhu 38.5C',
            'assessment' => 'ISPA Akut',
            'plan' => 'Paracetamol & istirahat',
            'primary_icd10' => 'J06.9',
        ], $this->dokter);

        $this->assertSame(1, $visit->invoice->items()->where('item_type', 'DOCTOR')->count());

        // 3. Sign & lock RME -> editing locked RME rejected -> Addendum created
        $lockedRecord = $rme->signAndLock($record, $this->dokter);
        $this->assertTrue($lockedRecord->is_locked);
        $this->assertNotEmpty($lockedRecord->electronic_signature_hash);

        try {
            $rme->saveSoap($visit->fresh(), [
                'subjective' => 'Tampered',
                'objective' => 'Tampered',
                'assessment' => 'Tampered',
                'plan' => 'Tampered',
                'primary_icd10' => 'J06.9',
            ], $this->dokter);
            $this->fail('Editing locked RME must throw DomainException.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        $addendum = $rme->addAddendum($lockedRecord, 'Pasien disarankan kontrol ulang 3 hari.', 'Edukasi tambahan', $this->dokter);
        $this->assertDatabaseHas('medical_record_addendums', ['id' => $addendum->id]);

        // 4. Prescription Allergy Check & FEFO Dispensing
        $amox = Medicine::where('code', 'OBT-AMX500')->firstOrFail();
        $pct = Medicine::where('code', 'OBT-PCT500')->firstOrFail();

        try {
            $pharmacy->createPrescription($visit->fresh(), [
                ['medicine_id' => $amox->id, 'qty' => 10, 'dosage' => '3x1'],
            ], $this->dokter);
            $this->fail('Prescribing penicillin to allergic patient without override must fail.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Alergi', $e->getMessage());
        }

        // Order Paracetamol 300 -> must draw 250 from earlier-expiring PCT-26A, then 50 from PCT-27B (FEFO!)
        $rx = $pharmacy->createPrescription($visit->fresh(), [
            ['medicine_id' => $pct->id, 'qty' => 300, 'dosage' => '3x1 prn demam'],
        ], $this->dokter);

        $dispensed = $pharmacy->dispense($rx, $this->farmasi);
        $this->assertSame('DISPENSED', $dispensed->status);

        $batchEarly = MedicineBatch::where('batch_no', 'PCT-26A')->firstOrFail();
        $batchLate = MedicineBatch::where('batch_no', 'PCT-27B')->firstOrFail();
        $this->assertSame(0, $batchEarly->stock_qty);
        $this->assertSame(450, $batchLate->stock_qty);

        // Double dispensing must be blocked
        try {
            $pharmacy->dispense($dispensed, $this->farmasi);
            $this->fail('Double dispensing must be blocked.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        // 5. Kasir Payment + Idempotency Key + Post-settlement Lock + Journal Verification
        $invoice = $visit->invoice->fresh('items');
        // ADM (25k) + DOC (150k) + ACT-EKG (120k) + 300x1000 (300k) = 595,000
        $this->assertEquals(595000.00, (float) $invoice->total_amount);

        $pay1 = $billing->pay($invoice, [
            'amount' => 595000,
            'method' => 'QRIS',
            'idempotency_key' => 'KSR-IDEMP-001',
        ], $this->kasir);
        $this->assertFalse($pay1['idempotent_replay']);
        $this->assertSame('PAID', $pay1['invoice']->status);
        $this->assertSame('COMPLETED', $visit->fresh()->status);

        // Exact same idempotency key replays without double-charging!
        $pay2 = $billing->pay($invoice, [
            'amount' => 595000,
            'method' => 'QRIS',
            'idempotency_key' => 'KSR-IDEMP-001',
        ], $this->kasir);
        $this->assertTrue($pay2['idempotent_replay']);
        $this->assertSame(1, $invoice->payments()->where('type', 'PAYMENT')->count());

        // Balanced Trial Balance & Income Statement
        $reports = $accounting->reports();
        $this->assertTrue($reports['balance_sheet']['balanced']);
        $this->assertEquals(595000.00, $reports['income_statement']['total_revenue']);
    }

    public function test_inpatient_bed_locking_prevents_double_booking_and_handles_transfer_and_discharge(): void
    {
        $reg = app(PatientRegistrationService::class);
        $inpatient = app(InpatientService::class);
        $billing = app(BillingService::class);

        $bed1 = Bed::where('code', 'VIP-1A')->firstOrFail();
        $bed2 = Bed::where('code', 'K1-1A')->firstOrFail();
        $umum = Insurer::where('code', 'UMUM')->firstOrFail();

        $v1 = $reg->registerVisit(['name' => 'Pasien Satu', 'gender' => 'male', 'visit_type' => 'RANAP', 'insurer_id' => $umum->id], $this->admin);
        $v2 = $reg->registerVisit(['name' => 'Pasien Dua', 'gender' => 'female', 'visit_type' => 'RANAP', 'insurer_id' => $umum->id], $this->admin);

        $adm1 = $inpatient->admit($v1, $bed1->id, 'VIP', $this->admin);
        $this->assertSame('OCCUPIED', $bed1->fresh()->status);

        // Double booking same bed must fail
        try {
            $inpatient->admit($v2, $bed1->id, 'VIP', $this->admin);
            $this->fail('Booking an occupied bed must throw DomainException.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        // Transfer bed releases old bed and occupies new bed
        $inpatient->transferBed($adm1, $bed2->id, 'Penyesuaian kelas perawatan', $this->admin);
        $this->assertSame('AVAILABLE', $bed1->fresh()->status);
        $this->assertSame('OCCUPIED', $bed2->fresh()->status);

        // Unpaid discharge rejected without settlement or authorized override
        try {
            $inpatient->discharge($adm1->fresh(), ['disposition' => 'PULANG', 'discharge_summary' => 'Membaik'], $this->admin);
            $this->fail('Unpaid non-BPJS discharge must fail without payment.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        $inv = $v1->invoice->fresh();
        $billing->pay($inv, ['amount' => (float) $inv->total_amount, 'method' => 'CASH', 'idempotency_key' => 'RANAP-PAY-1'], $this->kasir);

        $discharged = $inpatient->discharge($adm1->fresh(), ['disposition' => 'PULANG', 'discharge_summary' => 'Kondisi stabil pulang.'], $this->admin);
        $this->assertSame('DISCHARGED', $discharged->status);
        $this->assertSame('AVAILABLE', $bed2->fresh()->status);
    }

    public function test_igd_emergency_allows_unidentified_patient_without_nik_and_accounting_closing_locks_period(): void
    {
        $reg = app(PatientRegistrationService::class);
        $accounting = app(AccountingService::class);

        $igdVisit = $reg->registerVisit([
            'name' => 'Mr X (Korban Laka)',
            'nik' => null,
            'visit_type' => 'IGD',
            'triage_level' => 'MERAH',
            'chief_complaint' => 'Trauma kepala akut',
            'is_unidentified' => true,
        ], $this->admin);

        $this->assertSame('IGD', $igdVisit->visit_type);
        $this->assertSame('TRIAGE', $igdVisit->status);
        $this->assertTrue($igdVisit->patient->is_unidentified);

        // Unbalanced journal must be rejected
        try {
            $accounting->postJournal([
                'journal_date' => now()->toDateString(),
                'description' => 'Unbalanced',
            ], [
                ['account_code' => '1101', 'debit' => 100000, 'credit' => 0],
                ['account_code' => '4101', 'debit' => 0, 'credit' => 90000],
            ], $this->akuntansi);
            $this->fail('Unbalanced journal must be rejected.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        // Valid journal -> Reverse -> Close period -> Reject posting into closed period
        $journal = $accounting->postJournal([
            'journal_date' => now()->toDateString(),
            'description' => 'Pendapatan Tindakan',
        ], [
            ['account_code' => '1101', 'debit' => 100000, 'credit' => 0],
            ['account_code' => '4101', 'debit' => 0, 'credit' => 100000],
        ], $this->akuntansi);

        $rev = $accounting->reverseJournal($journal, 'Koreksi input nominal', $this->akuntansi);
        $this->assertSame($journal->id, $rev->reversal_of_id);

        $period = FiscalPeriod::where('period_code', now()->format('Y-m'))->firstOrFail();
        $accounting->closePeriod($period, $this->akuntansi);
        $this->assertSame('CLOSED', $period->fresh()->status);

        $this->expectException(DomainException::class);
        $accounting->postJournal([
            'journal_date' => now()->toDateString(),
            'description' => 'Posting after close',
        ], [
            ['account_code' => '1101', 'debit' => 50000, 'credit' => 0],
            ['account_code' => '4101', 'debit' => 0, 'credit' => 50000],
        ], $this->akuntansi);
    }
}
