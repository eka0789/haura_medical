<?php

namespace Tests\Feature\Simrs;

use App\Models\AuditLog;
use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\BreakGlassAccess;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use App\Services\Security\TotpService;
use App\Services\Simrs\PatientRegistrationService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SimrsMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase2IsoSecurityAndPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private User $dokter;

    private User $adminRs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SimrsMasterSeeder::class]);

        $this->dokter = $this->makeUserWithSubscription(['email' => 'dr.p2@rs.test'], 'dokter');
        $this->adminRs = $this->makeUserWithSubscription(['email' => 'admin.p2@rs.test'], 'admin_rs');
    }

    public function test_audit_log_hash_chain_is_intact_and_detects_direct_db_tampering(): void
    {
        AuditTrailService::record('test.event.one', 'security', null, null, null, ['step' => 1], null, null, $this->adminRs);
        AuditTrailService::record('test.event.two', 'security', null, null, null, ['step' => 2], null, null, $this->adminRs);

        $checkOk = AuditTrailService::verifyIntegrityChain(100);
        $this->assertTrue($checkOk['verified']);
        $this->assertGreaterThanOrEqual(2, $checkOk['checked_count']);

        // Simulate malicious raw DB modification bypassing Eloquent model guard
        $target = AuditLog::query()->whereNotNull('row_hash')->latest('id')->firstOrFail();
        DB::table('audit_logs')->where('id', $target->id)->update(['action' => 'tampered.action']);

        $checkTampered = AuditTrailService::verifyIntegrityChain(100);
        $this->assertFalse($checkTampered['verified']);
        $this->assertSame($target->id, $checkTampered['broken_at_id']);
    }

    public function test_totp_2fa_setup_login_challenge_recovery_code_and_disable_lifecycle(): void
    {
        $totp = app(TotpService::class);

        $this->actingAs($this->dokter)
            ->post('/account/security/2fa/prepare')
            ->assertRedirect();

        $secret = (string) session('pending_2fa_secret');
        $recoveryCodes = (array) session('pending_2fa_recovery_codes');
        $this->assertNotEmpty($secret);
        $this->assertCount(8, $recoveryCodes);

        // Wrong TOTP code rejected
        $this->actingAs($this->dokter)
            ->post('/account/security/2fa/confirm', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        // Confirm with valid RFC 6238 code
        $validCode = $totp->getCode($secret);
        $this->actingAs($this->dokter)
            ->post('/account/security/2fa/confirm', ['code' => $validCode])
            ->assertRedirect();

        $this->dokter->refresh();
        $this->assertTrue($this->dokter->hasTwoFactorEnabled());

        // Logout & attempt password login -> must redirect to /login/2fa challenge, not authenticated yet
        $this->post('/logout');
        $this->post('/login', [
            'email' => $this->dokter->email,
            'password' => 'password',
        ])->assertRedirect('/login/2fa');
        $this->assertGuest();

        // Invalid 2FA code fails
        $this->post('/login/2fa', ['code' => '999999'])
            ->assertSessionHasErrors('code');
        $this->assertGuest();

        // Valid recovery code completes login & consumes recovery code
        $this->post('/login/2fa', ['code' => $recoveryCodes[0]])
            ->assertRedirect('/simrs/dashboard');
        $this->assertAuthenticatedAs($this->dokter);

        $this->dokter->refresh();
        $this->assertCount(7, (array) $this->dokter->two_factor_recovery_codes);

        // Disable 2FA
        $this->actingAs($this->dokter)
            ->post('/account/security/2fa/disable', ['current_password' => 'password'])
            ->assertRedirect();
        $this->assertFalse($this->dokter->fresh()->hasTwoFactorEnabled());
    }

    public function test_break_the_glass_phi_read_log_and_uu_pdp_consent_portability(): void
    {
        $reg = app(PatientRegistrationService::class);
        $poli = Poliklinik::where('code', 'INT')->firstOrFail();
        $doctor = Doctor::where('poliklinik_id', $poli->id)->firstOrFail();

        $patient = $reg->createOrFindPatient([
            'nik' => '3273010101750099',
            'name' => 'Pasien Privasi Uji',
            'birth_date' => '1975-03-15',
            'gender' => 'male',
        ], $this->dokter);

        $visit = $reg->registerVisit([
            'patient_id' => $patient->id,
            'visit_type' => 'RAJAL',
            'poliklinik_id' => $poli->id,
            'doctor_id' => $doctor->id,
        ], $this->dokter);

        // Opening RME logs phi.read access
        $this->actingAs($this->dokter)
            ->get('/simrs/rme?visit_id='.$visit->id)
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'phi.read',
            'auditable_id' => (string) $visit->id,
            'user_id' => $this->dokter->id,
        ]);

        // Break-the-glass emergency access
        $this->actingAs($this->dokter)
            ->post('/simrs/privasi-keamanan/break-glass', [
                'patient_id' => $patient->id,
                'visit_id' => $visit->id,
                'emergency_reason' => 'Pasien syok anafilaksis di IGD butuh riwayat alergi segera.',
            ])
            ->assertRedirect();

        $bg = BreakGlassAccess::firstOrFail();
        $this->assertNull($bg->reviewed_at);

        // Negative RBAC: dokter cannot self-review Break-the-Glass (no simrs.privacy.manage)
        $this->actingAs($this->dokter)
            ->post("/simrs/privasi-keamanan/break-glass/{$bg->id}/review", [
                'review_notes' => 'Review sendiri tidak sah',
            ])
            ->assertStatus(403);

        // Admin RS reviews Break-the-Glass
        $this->actingAs($this->adminRs)
            ->post("/simrs/privasi-keamanan/break-glass/{$bg->id}/review", [
                'review_notes' => 'Terverifikasi kondisi kegawatdaruratan IGD.',
            ])
            ->assertRedirect();

        $this->assertNotNull($bg->fresh()->reviewed_at);

        // Record UU PDP consent with automatic 25-year retention
        $this->actingAs($this->adminRs)
            ->post('/simrs/privasi-keamanan/consents', [
                'patient_id' => $patient->id,
                'consent_type' => 'GENERAL_CONSENT',
                'status' => 'GRANTED',
                'notes' => 'Ditandatangani saat registrasi',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('patient_consents', [
            'patient_id' => $patient->id,
            'consent_type' => 'GENERAL_CONSENT',
            'status' => 'GRANTED',
        ]);

        // Export UU PDP portability JSON
        $exportRes = $this->actingAs($this->adminRs)
            ->getJson("/simrs/privasi-keamanan/patients/{$patient->id}/portability-export");

        $exportRes->assertOk()
            ->assertJsonPath('patient.medical_record_no', $patient->medical_record_no)
            ->assertJsonPath('regulation_basis', 'UU PDP & PMK 24/2022');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'phi.export_portability',
            'auditable_id' => (string) $patient->id,
        ]);
    }
}
