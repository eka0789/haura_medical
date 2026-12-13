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

        $rawPayload = $syncLog->retry_payload;
        if (! is_array($rawPayload) || $rawPayload === []) {
            $fallback = $syncLog->payload_summary['request'] ?? null;
            $encodedFallback = is_array($fallback) ? (json_encode($fallback) ?: '') : '';
            if (! is_array($fallback) || $fallback === [] || str_contains($encodedFallback, '[REDACTED]') || str_contains($encodedFallback, '***')) {
                return ApiResponse::error('Payload mentah tidak tersedia atau telah disensor; kirim ulang dari sumber data klinis.', 422, []);
            }
            $rawPayload = $fallback;
        }

        try {
            $response = $ss->fhir()->post($syncLog->resource_type, $rawPayload);

            $syncLog->update([
                'status' => 'reconciled',
                'attempts' => $syncLog->attempts + 1,
                'http_status' => 201,
                'external_id' => $response['id'] ?? $syncLog->external_id,
                'payload_summary' => [
                    'request' => PiiRedactor::redact($rawPayload),
                    'response' => PiiRedactor::redact($response),
                ],
                'retry_payload' => null,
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
