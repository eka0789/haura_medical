<?php

namespace Tests\Feature\Simrs;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SimrsMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase3HealthAndObservabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SimrsMasterSeeder::class]);
    }

    public function test_health_live_and_ready_endpoints_return_healthy_status(): void
    {
        $this->getJson('/health/live')
            ->assertOk()
            ->assertJsonPath('status', 'alive');

        $this->getJson('/health/ready')
            ->assertOk()
            ->assertJsonPath('status', 'ready')
            ->assertJsonPath('checks.database', true)
            ->assertJsonPath('checks.cache', true)
            ->assertJsonPath('checks.storage', true);
    }

    public function test_system_health_telemetry_is_restricted_to_admin_and_management_roles(): void
    {
        $this->getJson('/simrs/system-health')->assertStatus(401);

        $kasir = $this->makeUserWithSubscription(['email' => 'kasir.p3@rs.test'], 'kasir');
        $this->actingAs($kasir)->getJson('/simrs/system-health')->assertStatus(403);

        $dokter = $this->makeUserWithSubscription(['email' => 'dr.p3@rs.test'], 'dokter');
        $this->actingAs($dokter)->getJson('/simrs/system-health')->assertStatus(403);

        $adminRs = User::where('email', 'admin@simrs.local')->firstOrFail();
        $this->actingAs($adminRs)
            ->getJson('/simrs/system-health')
            ->assertOk()
            ->assertJsonStructure([
                'status',
                'version',
                'runtime' => ['php_version', 'db_driver', 'app_env'],
                'audit_chain' => ['verified', 'checked_count'],
                'operations' => ['failed_jobs_count', 'sync_failed_count', 'overdue_calibrations_count', 'pending_tbak_count'],
            ]);
    }

    public function test_iso_22301_dr_scripts_load_test_and_compliance_docs_exist(): void
    {
        $this->assertFileExists(base_path('scripts/backup-encrypted.sh'));
        $this->assertFileExists(base_path('scripts/restore-drill.sh'));
        $this->assertFileExists(base_path('scripts/load-test-k6.js'));
        $this->assertFileExists(base_path('docs/iso-compliance/ISO_27001_27799_STARKES_COMPLIANCE_PACKAGE.md'));
        $this->assertStringContainsString('postgres:', file_get_contents(base_path('deploy/docker-compose.yml')));
    }
}
