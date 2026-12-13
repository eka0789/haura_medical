<?php

namespace App\Support\Api;

use App\Helpers\ApiResponse;
use App\Services\Bpjs\BridgingV3;
use App\Support\Bpjs\BpjsMockRegistry;
use Illuminate\Http\JsonResponse;

class ExternalIntegrationResponder
{
    public function bpjs(BridgingV3 $bpjs, mixed $query, string $message = 'Sukses'): JsonResponse
    {
        $request = request();
        $isMockRequested = $request && ($request->header('X-Mock-Mode') === 'true' || $request->header('X-Mock') === 'true' || $request->boolean('mock'));
        $isNotConfigured = ! BpjsMockRegistry::isConfigured();

        if ($isMockRequested || $isNotConfigured) {
            $path = $request ? '/'.ltrim($request->path(), '/') : '';
            $method = $request ? $request->method() : 'GET';
            $mockData = BpjsMockRegistry::findMock($path, $method);

            if ($mockData) {
                if ($request) {
                    $request->attributes->set('is_mock_response', true);
                }

                $metaCode = (int) ($mockData['metaData']['code'] ?? 200);
                $metaMsg = (string) ($mockData['metaData']['message'] ?? 'Sukses (Simulasi Mock BPJS)');
                $responseData = $mockData['response'] ?? null;

                $httpStatus = ($metaCode >= 200 && $metaCode < 300)
                    ? 200
                    : (($metaCode >= 400 && $metaCode < 600) ? $metaCode : 422);

                $jsonResponse = response()->json([
                    'metaData' => [
                        'code' => (string) $metaCode,
                        'message' => $metaMsg,
                    ],
                    'response' => $responseData,
                ], $httpStatus);

                return $this->withMockHeaders($jsonResponse, $bpjs, 'Simulator Mock Response (Kredensial BPJS Belum Dikonfigurasi atau Header X-Mock-Mode Aktif)');
            }
        }

        if (! $query->exec()) {
            $bpjsCode = (string) ($bpjs->getError()['code'] ?? '500');
            $httpStatus = self::mapBpjsErrorToHttpStatus((int) $bpjsCode);

            $errorJson = response()->json([
                'metaData' => [
                    'code' => $bpjsCode,
                    'message' => $bpjs->getError()['message'],
                ],
                'response' => null,
            ], $httpStatus);

            return $this->withBpjsHeaders($errorJson, $bpjs);
        }

        return $this->withBpjsHeaders(
            ApiResponse::success($bpjs->getResponse(), $message),
            $bpjs
        );
    }

    public static function mapBpjsErrorToHttpStatus(int $bpjsCode): int
    {
        if ($bpjsCode >= 400 && $bpjsCode <= 599) {
            return $bpjsCode;
        }

        if ($bpjsCode >= 201 && $bpjsCode < 400) {
            return 422;
        }

        return 502;
    }

    protected function withBpjsHeaders(JsonResponse $response, BridgingV3 $bpjs): JsonResponse
    {
        $debugHeaders = $bpjs->getDebugHeadersSafe();
        $outboundPayload = $bpjs->getFinalOutboundPayload();
        $outboundQuery = $bpjs->getFinalOutboundQueryParams();

        if (is_array($outboundPayload)) {
            $outboundPayload = json_encode($outboundPayload, JSON_UNESCAPED_SLASHES);
        }

        if (is_array($outboundQuery)) {
            $outboundQuery = json_encode($outboundQuery, JSON_UNESCAPED_SLASHES);
        }

        return $response->withHeaders([
            'X-Gateway-Mode' => 'live',
            'X-Target-Url' => $bpjs->finalUrl,
            'X-Target-Method' => $bpjs->method,
            'X-Target-Cons-Id' => $debugHeaders['x_cons_id'] ?? '',
            'X-Target-Timestamp' => $debugHeaders['x_timestamp'] ?? '',
            'X-Target-User-Key-Masked' => $debugHeaders['user_key_masked'] ?? '',
            'X-Target-Signature-Present' => $debugHeaders['x_signature_present'] ?? 'no',
            'X-Target-Payload' => base64_encode((string) ($outboundPayload ?? '')),
            'X-Target-Query' => base64_encode((string) ($outboundQuery ?? '')),
        ]);
    }

    protected function withMockHeaders(JsonResponse $response, BridgingV3 $bpjs, string $note): JsonResponse
    {
        return $response->withHeaders([
            'X-Gateway-Mode' => 'mock-simulation',
            'X-Gateway-Note' => $note,
            'X-Target-Method' => $bpjs->method ?: 'GET',
        ]);
    }
}
