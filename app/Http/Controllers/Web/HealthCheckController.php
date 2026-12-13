<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\IntegrationSyncLog;
use App\Models\Simrs\DiagnosticOrder;
use App\Models\Simrs\MedicalEquipment;
use App\Models\Simrs\SbarHandover;
use App\Services\Audit\AuditTrailService;
use App\Support\SystemVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HealthCheckController extends Controller
{
    public function live(): JsonResponse
    {
        return response()->json([
            'status' => 'alive',
            'service' => config('app.name', 'HAURA MEDICAL'),
            'version' => SystemVersion::CURRENT_VERSION,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function ready(): JsonResponse
    {
        $checks = [
            'database' => false,
            'cache' => false,
            'storage' => false,
        ];

        try {
            DB::select('SELECT 1');
            $checks['database'] = true;
        } catch (\Throwable) {
            $checks['database'] = false;
        }

        try {
            $probeKey = 'health_probe_'.bin2hex(random_bytes(4));
            Cache::put($probeKey, 'ok', 10);
            $checks['cache'] = Cache::get($probeKey) === 'ok';
            Cache::forget($probeKey);
        } catch (\Throwable) {
            $checks['cache'] = false;
        }

        try {
            $checks['storage'] = is_writable(storage_path('framework/cache')) || is_writable(storage_path());
        } catch (\Throwable) {
            $checks['storage'] = false;
        }

        $allHealthy = ! in_array(false, $checks, true);

        return response()->json([
            'status' => $allHealthy ? 'ready' : 'degraded',
            'checks' => $checks,
            'version' => SystemVersion::CURRENT_VERSION,
            'timestamp' => now()->toIso8601String(),
        ], $allHealthy ? 200 : 503);
    }

    public function systemTelemetry(): JsonResponse
    {
        $auditChain = AuditTrailService::verifyIntegrityChain(250);

        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $syncFailed = Schema::hasTable('integration_sync_logs')
            ? IntegrationSyncLog::query()->where('status', 'FAILED')->count()
            : 0;
        $overdueCalibrations = Schema::hasTable('medical_equipments')
            ? MedicalEquipment::query()->whereDate('next_calibration_due', '<', now()->toDateString())->count()
            : 0;
        $pendingTbak = Schema::hasTable('sbar_handovers')
            ? SbarHandover::query()->where('status', 'PENDING_TBAK')->count()
            : 0;
        $unackCritical = Schema::hasTable('diagnostic_orders')
            ? DiagnosticOrder::query()->where('is_critical', true)->whereNull('critical_acknowledged_at')->count()
            : 0;

        return response()->json([
            'status' => 'ok',
            'version' => SystemVersion::CURRENT_VERSION,
            'runtime' => [
                'php_version' => PHP_VERSION,
                'db_driver' => DB::connection()->getDriverName(),
                'app_env' => app()->environment(),
            ],
            'audit_chain' => $auditChain,
            'operations' => [
                'failed_jobs_count' => $failedJobs,
                'sync_failed_count' => $syncFailed,
                'overdue_calibrations_count' => $overdueCalibrations,
                'pending_tbak_count' => $pendingTbak,
                'unacknowledged_critical_count' => $unackCritical,
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
