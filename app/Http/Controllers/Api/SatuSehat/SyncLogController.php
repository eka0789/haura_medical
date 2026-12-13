<?php

namespace App\Http\Controllers\Api\SatuSehat;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\IntegrationSyncLog;
use App\SatuSehat\SatuSehatManager;
use App\Support\Security\PiiRedactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class SyncLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = IntegrationSyncLog::query()->latest('id');

        $target = $request->query('target') ?? $request->query('provider');
        if ($target) {
            $query->where('target', strtoupper((string) $target));
        }
        if ($request->filled('status')) {
            $query->where('status', strtolower((string) $request->query('status')));
        }

        $logs = $query->limit(100)->get();

        return ApiResponse::success([
            'items' => $logs,
            'summary' => [
                'total' => IntegrationSyncLog::count(),
                'failed' => IntegrationSyncLog::where('status', 'failed')->count(),
                'synced' => IntegrationSyncLog::whereIn('status', ['success', 'reconciled'])->count(),
            ],
        ], 'Daftar log sinkronisasi integrasi berhasil diambil', 200);
    }

    public function retry(IntegrationSyncLog $syncLog, SatuSehatManager $ss): JsonResponse
    {
        if ($syncLog->target !== 'SATUSEHAT') {
            return ApiResponse::error('Retry endpoint ini khusus untuk target SATUSEHAT', 422, []);
        }

        if (in_array($syncLog->status, ['success', 'reconciled'], true) && $syncLog->external_id) {
            return ApiResponse::success($syncLog->fresh(), 'Resource sudah tersinkronisasi (idempotent)', 200);
        }

        $payload = $syncLog->payload_summary['request'] ?? null;
        if (! is_array($payload) || $payload === []) {
            return ApiResponse::error('Payload tersimpan tidak tersedia untuk retry', 422, []);
        }

        try {
            $response = $ss->fhir()->post($syncLog->resource_type, $payload);

            $syncLog->update([
                'status' => 'reconciled',
                'attempts' => $syncLog->attempts + 1,
                'http_status' => 201,
                'external_id' => $response['id'] ?? $syncLog->external_id,
                'payload_summary' => [
                    'request' => $payload,
                    'response' => PiiRedactor::redact($response),
                ],
                'error_message' => null,
                'last_attempted_at' => now(),
                'synced_at' => now(),
            ]);

            return ApiResponse::success($syncLog->fresh(), 'Retry sinkronisasi SATUSEHAT berhasil', 200);
        } catch (Throwable $e) {
            $syncLog->update([
                'status' => 'failed',
                'attempts' => $syncLog->attempts + 1,
                'error_message' => $e->getMessage(),
                'last_attempted_at' => now(),
            ]);

            return ApiResponse::error('Retry sinkronisasi gagal: '.$e->getMessage(), 502, $syncLog->fresh());
        }
    }
}
