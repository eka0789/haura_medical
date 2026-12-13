<?php

namespace Tests\Feature\Simrs;

use App\Http\Middleware\EnsureKioskOrApiAuth;
use App\Models\Antrean;
use App\Models\Doctor;
use App\Models\IntegrationSyncLog;
use App\Models\Poliklinik;
use App\Models\Simrs\ChartOfAccount;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\MedicineBatch;
use App\Models\Simrs\Prescription;
use App\Models\User;
use App\Services\Simrs\AccountingService;
use App\Services\Simrs\BillingService;
use App\Services\Simrs\DocumentNumberService;
use App\Services\Simrs\MedicalRecordService;
use App\Services\Simrs\PatientRegistrationService;
use App\Services\Simrs\PharmacyService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SimrsMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SimrsAuditRemediationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SimrsMasterSeeder::class]);
    }

    public function test_simrs_api_enforces_strict_rbac_and_blocks_client_or_wrong_role(): void
    {
        $client = $this->makeUserWithSubscription(['email' => 'api-client@rs.test'], 'client');
        $clientToken = $client->createToken('api-key')->plainTextToken;

        $this->withToken($clientToken)->getJson('/api/v1/simrs/patients')->assertStatus(403);
        $this->withToken($clientToken)->getJson('/api/v1/simrs/accounting/reports')->assertStatus(403);
        $this->withToken($clientToken)->postJson('/api/v1/simrs/patients', [
            'name' => 'Unauthorized',
            'gender' => 'male',
        ])->assertStatus(403);

        // Kasir cannot read patients or sign RME, but can pay invoices
        $kasir = $this->makeUserWithSubscription(['email' => 'kasir-api@rs.test'], 'kasir');
        $kasirToken = $kasir->createToken('kasir-key')->plainTextToken;

        $this->withToken($kasirToken)->getJson('/api/v1/simrs/patients')->assertStatus(403);

        $pendaftaran = $this->makeUserWithSubscription(['email' => 'reg-api@rs.test'], 'pendaftaran');
        $regToken = $pendaftaran->createToken('reg-key')->plainTextToken;

        $this->withToken($regToken)->postJson('/api/v1/simrs/patients', [
            'nik' => '3273010101909999',
            'name' => 'Pasien Terotorisasi',
            'gender' => 'male',
        ])->assertStatus(201);

        $this->withToken($regToken)->getJson('/api/v1/simrs/patients')->assertOk();
    }

    public function test_expired_sanctum_tokens_are_rejected_with_401(): void
    {
        $user = $this->makeUserWithSubscription(['email' => 'exp@rs.test'], 'pendaftaran');
        $expired = $user->createToken('expired-key', ['*'], now()->subMinute());

        $this->withToken($expired->plainTextToken)
            ->getJson('/api/v1/simrs/patients')
            ->assertStatus(401);

        // Global expiration check when expires_at is null
        config(['sanctum.expiration' => 60]);
        $old = $user->createToken('old-key');
        DB::table('personal_access_tokens')
            ->where('id', $old->accessToken->id)
            ->update(['created_at' => now()->subMinutes(120)]);

        $this->withToken($old->plainTextToken)
            ->getJson('/api/v1/simrs/patients')
            ->assertStatus(401);
    }

    public function test_apm_page_does_not_leak_static_kiosk_token_and_uses_ephemeral_session(): void
    {
        config(['app.kiosk_token' => 'super-secret-kiosk-device-key']);

        $response = $this->get('/apm');
        $response->assertOk()
            ->assertDontSee('super-secret-kiosk-device-key')
            ->assertInertia(fn ($page) => $page
                ->component('Apm/Kiosk')
                ->missing('kioskToken')
                ->has('kioskSessionToken')
            );

        $props = $response->original->getData()['page']['props'];
        $sessionToken = $props['kioskSessionToken'] ?? '';
        $this->assertNotEmpty($sessionToken);
        $this->assertSame('', EnsureKioskOrApiAuth::expectedKioskToken() === 'super-secret-kiosk-device-key' ? '' : 'ok');

        $this->getJson('/api/apm-api/status-antrean')->assertStatus(401);

        $this->withHeader('X-KIOSK-SESSION', $sessionToken)
            ->getJson('/api/apm-api/status-antrean')
            ->assertOk();
    }

    public function test_satusehat_retry_replays_unmasked_encrypted_payload(): void
    {
        config([
            'services.satusehat.env' => 'DEV',
            'services.satusehat.auth_dev' => 'https://satusehat-auth.test/oauth2/v1',
            'services.satusehat.fhir_dev' => 'https://satusehat-fhir.test/fhir-r4/v1',
            'services.satusehat.client_id_dev' => 'cid',
            'services.satusehat.client_secret_dev' => 'csec',
            'services.satusehat.org_id_dev' => 'ORG-RS-01',
        ]);

        $this->actingAsApiClient();

        Http::fake([
            'https://satusehat-auth.test/*' => Http::response(['access_token' => 'tok-123', 'expires_in' => 3600], 200),
            'https://satusehat-fhir.test/fhir-r4/v1/Patient' => Http::sequence()
                ->push(['issue' => [['details' => ['text' => 'Timeout']]]], 500)
                ->push(['resourceType' => 'Patient', 'id' => 'PAT-UNMASKED-1'], 201),
        ]);

        $this->postJson('/api/v1/satu-sehat/patient/send', [
            'nik' => '3273010101908888',
            'name' => 'Budi Santoso',
            'gender' => 'male',
            'birth_date' => '1990-01-01',
        ])->assertStatus(500);

        $log = IntegrationSyncLog::where('resource_type', 'Patient')->where('status', 'failed')->firstOrFail();
        // Summary stays masked
        $this->assertStringContainsString('*', (string) ($log->payload_summary['request']['identifier'][0]['value'] ?? ''));
        // Retry payload stores real value encrypted at rest
        $this->assertSame('3273010101908888', $log->retry_payload['identifier'][0]['value'] ?? null);

        $this->postJson("/api/v1/satu-sehat/sync-logs/{$log->id}/retry")
            ->assertOk()
            ->assertJsonPath('response.external_id', 'PAT-UNMASKED-1');

        $this->assertNull($log->fresh()->retry_payload);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/Patient')) {
                return false;
            }

            return str_contains($request->body(), '3273010101908888') && str_contains($request->body(), 'Budi Santoso');
        });
    }

    public function test_web_separation_of_duties_prevents_cross_role_clinical_and_financial_mutations(): void
    {
        $reg = app(PatientRegistrationService::class);
        $rmeSvc = app(MedicalRecordService::class);
        $admin = User::where('email', 'admin@simrs.local')->firstOrFail();

        $perawat = $this->makeUserWithSubscription(['email' => 'perawat-sod@rs.test'], 'perawat');
        $dokter = $this->makeUserWithSubscription(['email' => 'dokter-sod@rs.test'], 'dokter');
        $manajemen = $this->makeUserWithSubscription(['email' => 'mgmt-sod@rs.test'], 'manajemen');
        $akuntansi = $this->makeUserWithSubscription(['email' => 'acc-sod@rs.test'], 'akuntansi');

        $visit = $reg->registerVisit(['name' => 'Pasien SoD', 'gender' => 'male', 'visit_type' => 'RAJAL'], $admin);
        $record = $rmeSvc->saveSoap($visit, [
            'subjective' => 'Batuk',
            'objective' => 'Ronkhi -',
            'assessment' => 'ISPA',
            'plan' => 'Istirahat',
            'primary_icd10' => 'J06.9',
        ], $dokter);

        // Perawat cannot sign/lock TTE RME or prescribe
        $this->actingAs($perawat)->post("/simrs/rme/record/{$record->id}/sign")->assertForbidden();
        $this->actingAs($perawat)->post("/simrs/rme/visit/{$visit->id}/prescription", [])->assertForbidden();

        // Dokter cannot dispense/stock pharmacy
        $this->actingAs($dokter)->get('/simrs/farmasi')->assertForbidden();

        // Manajemen is read-only: cannot mutate master data or close period
        $this->actingAs($manajemen)->get('/simrs/master-data')->assertOk();
        $this->actingAs($manajemen)->post('/simrs/master-data/poliklinik', ['code' => 'TST', 'name' => 'Test'])->assertForbidden();

        // Akuntansi can view Kasir, cannot pay/void/refund
        $this->actingAs($akuntansi)->get('/simrs/kasir')->assertOk();
        $this->actingAs($akuntansi)->post("/simrs/kasir/invoice/{$visit->invoice->id}/void", ['reason' => 'Test'])->assertForbidden();
    }

    public function test_accounting_invariants_for_deposit_return_opname_and_refund_hold(): void
    {
        $admin = User::where('email', 'admin@simrs.local')->firstOrFail();
        $dokter = User::where('email', 'dokter@simrs.local')->firstOrFail();
        $farmasi = User::where('email', 'farmasi@simrs.local')->firstOrFail();
        $kasir = User::where('email', 'kasir@simrs.local')->firstOrFail();

        $reg = app(PatientRegistrationService::class);
        $pharmacy = app(PharmacyService::class);
        $billing = app(BillingService::class);
        $accounting = app(AccountingService::class);

        $poli = Poliklinik::where('code', 'INT')->firstOrFail();
        $doc = Doctor::where('poliklinik_id', $poli->id)->firstOrFail();
        $umum = Insurer::where('code', 'UMUM')->firstOrFail();

        $visit = $reg->registerVisit([
            'name' => 'Pasien Invariant',
            'gender' => 'female',
            'visit_type' => 'RAJAL',
            'poliklinik_id' => $poli->id,
            'doctor_id' => $doc->id,
            'insurer_id' => $umum->id,
        ], $admin);

        // 1. Prescribe & dispense Paracetamol (300 tablets: 250 from PCT-26A, 50 from PCT-27B), then return!
        $pct = Medicine::where('code', 'OBT-PCT500')->firstOrFail();
        $rx = $pharmacy->createPrescription($visit, [['medicine_id' => $pct->id, 'qty' => 300, 'dosage' => '3x1']], $dokter);
        $dispensed = $pharmacy->dispense($rx, $farmasi);

        $pharmacy->returnDispensed($dispensed, 'Batal tebus', $farmasi);
        $this->assertSame(250, MedicineBatch::where('batch_no', 'PCT-26A')->value('stock_qty'));
        $this->assertSame(500, MedicineBatch::where('batch_no', 'PCT-27B')->value('stock_qty'));
        $this->assertSame(25000.0, (float) $visit->invoice->fresh()->total_amount);

        // 2. Stock opname posts GL variance
        $batchEarly = MedicineBatch::where('batch_no', 'PCT-26A')->firstOrFail();
        $pharmacy->stockOpname($batchEarly->id, 240, 'Selisih rusak 10 tab', $farmasi);
        $this->assertDatabaseHas('journals', ['description' => 'Penyesuaian Stok Opname Paracetamol 500 mg Tablet (PCT-26A)']);

        // 3. Deposit + final QRIS payment settles invoice and clears Deposit Liability (2101) to Revenue (4101)
        $invoice = $visit->invoice->fresh();
        $billing->applyDiscountAndDeposit($invoice, 0, 10000, $kasir);
        $billing->pay($invoice->fresh(), ['amount' => 15000, 'method' => 'QRIS', 'idempotency_key' => 'INV-DEP-1'], $kasir);

        $reports = $accounting->reports();
        $this->assertTrue($reports['balance_sheet']['balanced']);
        $depositAcc = collect($reports['trial_balance'])->firstWhere('code', '2101');
        $this->assertEquals(0.0, (float) ($depositAcc['ending_balance'] ?? -1));

        // 4. Refund QRIS payment credits Bank (1102) & keeps PARTIAL because deposit remains
        $refunded = $billing->refundPayment($invoice->fresh(), 15000, 'Koreksi pembayaran', $kasir);
        $this->assertSame('PARTIAL', $refunded->status);
        $this->assertDatabaseHas('payments', ['invoice_id' => $invoice->id, 'type' => 'REFUND', 'method' => 'QRIS']);
    }

    public function test_document_number_service_exceeds_four_digits_without_wrapping(): void
    {
        $numbers = app(DocumentNumberService::class);
        $n1 = $numbers->next('TST-202612-', 4, fn () => 9999);
        $n2 = $numbers->next('TST-202612-', 4, fn () => 9999);

        $this->assertSame('TST-202612-10000', $n1);
        $this->assertSame('TST-202612-10001', $n2);
    }

    public function test_antrol_sync_deduplicates_failed_logs_and_caps_at_five_attempts(): void
    {
        Antrean::create([
            'kode_booking' => 'BK-FAIL-DEDUP',
            'jenispasien' => 'JKN',
            'kodepoli' => 'INT',
            'namapoli' => 'PENYAKIT DALAM',
            'kodedokter' => '101',
            'namadokter' => 'dr. Budi',
            'tanggalperiksa' => now()->toDateString(),
            'nomorantrean' => 'A-099',
            'status' => 'Check-In',
            'task3_waktu' => (int) round(microtime(true) * 1000),
        ]);

        Http::fake(['*' => Http::response(['metadata' => ['code' => 500, 'message' => 'Down']], 500)]);

        for ($i = 0; $i < 7; $i++) {
            $this->artisan('simrs:sync-antrol', ['--date' => now()->toDateString()])->assertExitCode(0);
        }

        $logs = IntegrationSyncLog::where('target', 'BPJS_ANTROL')->where('external_id', 'BK-FAIL-DEDUP')->get();
        $this->assertCount(1, $logs);
        $this->assertSame(5, $logs->first()->attempts);
    }
}
