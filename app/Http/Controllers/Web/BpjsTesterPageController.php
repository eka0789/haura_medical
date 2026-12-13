<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\GatewayLog;
use App\Services\Bpjs\BaseBridgingV3;
use App\Support\Bpjs\BpjsTesterCatalog;
use App\Support\Security\PiiRedactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class BpjsTesterPageController extends Controller
{
    public function __invoke(BpjsTesterCatalog $catalog): Response
    {
        return Inertia::render('Bpjs/Tester', [
            'endpointGroups' => $catalog->groups(),
            'systemLabel' => 'BPJS',
        ]);
    }

    public function encryptPreview(Request $request): JsonResponse
    {
        $payload = $request->input('payload');
        $consId = (string) ($request->input('cons_id') ?: config('services.bpjs_v3.cons_id', '12345'));
        $secretKey = (string) ($request->input('secret_key') ?: config('services.bpjs_v3.secret_key', 'userSecret123'));
        $timestamp = (string) ($request->input('timestamp') ?: time());
        $userKey = (string) ($request->input('user_key') ?: config('services.bpjs_v3.user_key', 'userKeyBPJS99'));

        $key = $consId.$secretKey.$timestamp;
        $signature = base64_encode(hash_hmac('sha256', $consId.'&'.$timestamp, $secretKey, true));

        $metaData = [
            'code' => '200',
            'message' => 'Sukses',
        ];

        $dataToEncrypt = $payload;
        if (is_array($payload) && array_key_exists('response', $payload)) {
            $dataToEncrypt = $payload['response'];
            if (isset($payload['metaData'])) {
                $metaData = $payload['metaData'];
            }
        }

        try {
            $ciphertext = BaseBridgingV3::stringEncrypt($key, $dataToEncrypt);
            $keyHash = hash('sha256', $key);
            $iv = substr(hex2bin($keyHash), 0, 16);

            return response()->json([
                'success' => true,
                'raw_bpjs_response' => [
                    'metaData' => $metaData,
                    'response' => $ciphertext,
                ],
                'crypto_details' => [
                    'algorithm' => 'AES-256-CBC',
                    'compression' => 'LZ-String (EncodedURIComponent)',
                    'cons_id' => $consId,
                    'secret_key_masked' => PiiRedactor::maskString($secretKey),
                    'timestamp' => $timestamp,
                    'derived_key' => $consId.'+'.substr($secretKey, 0, 2).'***+'.$timestamp,
                    'signature_hmac_sha256' => $signature,
                    'user_key_masked' => PiiRedactor::maskString($userKey),
                    'iv_hex' => bin2hex($iv),
                    'plain_byte_size' => strlen(is_string($dataToEncrypt) ? $dataToEncrypt : (string) json_encode($dataToEncrypt)),
                    'encrypted_byte_size' => strlen($ciphertext),
                ],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function decryptPreview(Request $request): JsonResponse
    {
        $ciphertext = (string) $request->input('ciphertext');
        $consId = (string) ($request->input('cons_id') ?: config('services.bpjs_v3.cons_id', '12345'));
        $secretKey = (string) ($request->input('secret_key') ?: config('services.bpjs_v3.secret_key', 'userSecret123'));
        $timestamp = (string) ($request->input('timestamp') ?: time());

        $key = $consId.$secretKey.$timestamp;

        try {
            $decrypted = BaseBridgingV3::stringDecrypt($key, $ciphertext);

            return response()->json([
                'success' => true,
                'decrypted' => $decrypted,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function logSimulation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['nullable', 'string', 'max:255'],
            'method' => ['nullable', 'string', 'in:GET,POST,PUT,DELETE,PATCH'],
            'duration_ms' => ['nullable', 'integer', 'min:0', 'max:120000'],
            'response_time_ms' => ['nullable', 'integer', 'min:0', 'max:120000'],
            'status_code' => ['nullable', 'integer', 'between:100,599'],
            'payload' => ['nullable'],
            'request_payload' => ['nullable'],
            'summary' => ['nullable', 'string', 'max:500'],
            'response_summary' => ['nullable'],
        ]);

        $user = $request->user();
        $endpoint = (string) ($validated['endpoint'] ?? '/api/v1/bpjs/simulator');
        $method = strtoupper((string) ($validated['method'] ?? 'GET'));
        $durationMs = (int) ($validated['response_time_ms'] ?? $validated['duration_ms'] ?? 120);
        $statusCode = (int) ($validated['status_code'] ?? 200);

        $rawPayload = $validated['request_payload'] ?? $validated['payload'] ?? null;
        $safePayload = is_array($rawPayload) ? PiiRedactor::redact($rawPayload) : null;

        $rawSummary = $validated['response_summary'] ?? $validated['summary'] ?? 'Simulasi web tester';
        $safeSummary = is_array($rawSummary)
            ? PiiRedactor::redact($rawSummary)
            : ['message' => mb_substr((string) $rawSummary, 0, 500)];

        try {
            GatewayLog::create([
                'user_id' => $user?->id,
                'client_name' => $user?->name ?? 'Demo Client',
                'client_email' => $user?->email,
                'endpoint' => $endpoint,
                'method' => $method,
                'service' => GatewayLog::detectService($endpoint),
                'status_code' => $statusCode,
                'response_time_ms' => $durationMs,
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'request_payload' => $safePayload,
                'response_summary' => $safeSummary,
                'is_mock' => true,
            ]);

            if ($user) {
                $quotaNow = now('Asia/Jakarta');
                $today = $quotaNow->format('Y-m-d');
                $ttl = (int) $quotaNow->diffInSeconds($quotaNow->copy()->endOfDay()) + 1;
                $cacheKey = "client_req_{$user->id}_{$today}";
                Cache::add($cacheKey, 0, $ttl);
                Cache::increment($cacheKey);
            }

            return response()->json(['success' => true]);
        } catch (Throwable) {
            return response()->json(['success' => false, 'error' => 'Gagal mencatat log simulasi.'], 500);
        }
    }
}
