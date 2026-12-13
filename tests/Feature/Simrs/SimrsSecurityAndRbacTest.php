<?php

namespace Tests\Feature\Simrs;

use App\Models\AuditLog;
use App\Models\Simrs\Journal;
use App\Models\Simrs\JournalLine;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\MedicineBatch;
use App\Models\Simrs\StockMovement;
use App\Models\User;
use App\Services\Simrs\AccountingService;
use App\Services\Simrs\MedicalRecordService;
use App\Services\Simrs\PatientRegistrationService;
use App\Support\Security\PiiRedactor;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SimrsMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class SimrsSecurityAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SimrsMasterSeeder::class]);
    }

    public function test_unauthenticated_api_endpoints_return_401(): void
    {
        $this->getJson('/api/v1/bpjs/peserta?nomor=0001&tipe=1')->assertStatus(401);
        $this->getJson('/api/v1/satu-sehat/sync-logs')->assertStatus(401);
        $this->getJson('/api/v1/simrs/patients')->assertStatus(401);
        $this->postJson('/api/apm-api/check-in', ['kodebooking' => 'X'])->assertStatus(401);
    }

    public function test_strict_role_isolation_blocks_unauthorized_simrs_modules(): void
    {
        $kasir = $this->makeUserWithSubscription(['email' => 'kasir@rs.test'], 'kasir');
        $farmasi = $this->makeUserWithSubscription(['email' => 'farmasi@rs.test'], 'farmasi');
        $pendaftaran = $this->makeUserWithSubscription(['email' => 'pendaftaran@rs.test'], 'pendaftaran');
        $dokter = $this->makeUserWithSubscription(['email' => 'dokter@rs.test'], 'dokter');

        // Kasir cannot view or edit RME or Accounting or Farmasi
        $this->actingAs($kasir)->get('/simrs/rme')->assertForbidden();
        $this->actingAs($kasir)->get('/simrs/farmasi')->assertForbidden();
        $this->actingAs($kasir)->get('/simrs/kasir')->assertOk();

        // Farmasi cannot view Kasir, RME, or Akuntansi
        $this->actingAs($farmasi)->get('/simrs/kasir')->assertForbidden();
        $this->actingAs($farmasi)->get('/simrs/akuntansi')->assertForbidden();
        $this->actingAs($farmasi)->get('/simrs/rme')->assertForbidden();
        $this->actingAs($farmasi)->get('/simrs/farmasi')->assertOk();

        // Pendaftaran cannot access Kasir, RME, or Akuntansi
        $this->actingAs($pendaftaran)->get('/simrs/kasir')->assertForbidden();
        $this->actingAs($pendaftaran)->get('/simrs/rme')->assertForbidden();
        $this->actingAs($pendaftaran)->get('/simrs/registrasi')->assertOk();

        // Dokter can access RME & Dashboard, cannot access Kasir void / Akuntansi / Master Data
        $this->actingAs($dokter)->get('/simrs/rme')->assertOk();
        $this->actingAs($dokter)->get('/simrs/kasir')->assertForbidden();
        $this->actingAs($dokter)->get('/simrs/akuntansi')->assertForbidden();
        $this->actingAs($dokter)->get('/simrs/master-data')->assertForbidden();
    }

    public function test_mass_assignment_of_subscription_ends_at_is_blocked(): void
    {
        $user = User::create([
            'name' => 'Attacker',
            'email' => 'attacker@test.id',
            'password' => bcrypt('Password123'),
            'subscription_ends_at' => now()->addYears(10),
        ]);

        $this->assertNull($user->fresh()->subscription_ends_at);
    }

    public function test_immutable_records_cannot_be_updated_or_deleted(): void
    {
        $admin = User::where('email', 'admin@simrs.local')->firstOrFail();

        $audit = AuditLog::create([
            'user_id' => $admin->id,
            'actor_name' => $admin->name,
            'action' => 'test.immutable',
            'module' => 'test',
            'created_at' => now(),
        ]);

        try {
            $audit->update(['action' => 'tampered']);
            $this->fail('AuditLog update should throw LogicException');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        try {
            $audit->delete();
            $this->fail('AuditLog delete should throw LogicException');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        // Journal & JournalLine immutability
        $accounting = app(AccountingService::class);
        $journal = $accounting->postJournal([
            'journal_date' => now()->toDateString(),
            'description' => 'Test Immutability',
        ], [
            ['account_code' => '1101', 'debit' => 50000, 'credit' => 0],
            ['account_code' => '4101', 'debit' => 0, 'credit' => 50000],
        ], $admin);

        $this->expectException(LogicException::class);
        $journal->update(['description' => 'Tampered']);
    }

    public function test_stock_movement_and_addendum_are_immutable(): void
    {
        $admin = User::where('email', 'admin@simrs.local')->firstOrFail();
        $med = Medicine::firstOrFail();
        $batch = MedicineBatch::where('medicine_id', $med->id)->firstOrFail();

        $movement = StockMovement::create([
            'medicine_id' => $med->id,
            'medicine_batch_id' => $batch->id,
            'movement_type' => 'IN',
            'qty_delta' => 10,
            'balance_after' => $batch->stock_qty + 10,
            'user_id' => $admin->id,
            'created_at' => now(),
        ]);

        try {
            $movement->delete();
            $this->fail('StockMovement delete should throw LogicException');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        $reg = app(PatientRegistrationService::class);
        $rmeSvc = app(MedicalRecordService::class);
        $visit = $reg->registerVisit(['name' => 'Pasien Lock', 'gender' => 'male', 'visit_type' => 'RAJAL'], $admin);
        $record = $rmeSvc->saveSoap($visit, [
            'subjective' => 'Demam 2 hari',
            'objective' => 'T 38C',
            'assessment' => 'Febris',
            'plan' => 'Paracetamol',
            'primary_icd10' => 'J06.9',
        ], $admin);
        $record = $rmeSvc->signAndLock($record, $admin);
        $addendum = $rmeSvc->addAddendum($record, 'Koreksi catatan tambahan', 'Clarification', $admin);

        $this->expectException(LogicException::class);
        $addendum->update(['note' => 'Altered']);
    }

    public function test_pii_redactor_masks_sensitive_fields_and_demo_login_disabled_in_standalone(): void
    {
        $redacted = PiiRedactor::redact([
            'nik' => '3273010101900001',
            'password' => 'SecretPass123!',
            'access_token' => 'tok_abcdef123456',
            'noKartu' => '0001827364521',
            'safe_code' => 'INT',
        ]);

        $this->assertNotSame('3273010101900001', $redacted['nik']);
        $this->assertSame('[REDACTED]', $redacted['password']);
        $this->assertSame('[REDACTED]', $redacted['access_token']);
        $this->assertNotSame('0001827364521', $redacted['noKartu']);
        $this->assertSame('INT', $redacted['safe_code']);

        config(['app.standalone' => true]);
        $this->post('/demo-login')->assertForbidden();
    }
}
