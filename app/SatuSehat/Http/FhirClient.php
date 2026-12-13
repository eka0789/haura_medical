<?php

namespace App\SatuSehat\Http;

use App\Models\IntegrationSyncLog;
use App\SatuSehat\Auth\OAuth2Client;
use App\SatuSehat\Contracts\HttpClientInterface;
use App\SatuSehat\Support\Config;
use App\Support\Security\PiiRedactor;
use Illuminate\Support\Facades\Log;
use Throwable;

class FhirClient
{
    public function __construct(
        private readonly Config $config,
        private readonly HttpClientInterface $http,
        private readonly OAuth2Client $oauth,
    ) {}

    public function get(string $resource, array $params = []): array
    {
        return $this->execute('GET', $resource, null, $params);
    }

    public function post(string $resource, array $payload): array
    {
        return $this->execute('POST', $resource, $payload);
    }

    public function put(string $resource, array $payload): array
    {
        return $this->execute('PUT', $resource, $payload);
    }

    public function patch(string $resource, array $payload): array
    {
        return $this->execute('PATCH', $resource, $payload);
    }

    public function delete(string $resource): array
    {
        return $this->execute('DELETE', $resource);
    }

    private function execute(string $method, string $resource, ?array $body = null, array $params = []): array
    {
        $creds = $this->config->credentials();
        $opts = $this->config->httpOptions();
        $url = rtrim($creds['fhir_url'], '/').'/'.ltrim($resource, '/');

        if ($params !== []) {
            $url .= '?'.http_build_query($params);
        }

        $bodyStr = $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $token = $this->oauth->token();
        $headers = $this->buildHeaders($token);
        $maxRetries = max(0, min(3, (int) ($opts['max_retries'] ?? 2)));
        $attempt = 0;

        do {
            $attempt++;
            $result = $this->http->request($method, $url, $headers, $bodyStr);

            if ($result['status'] === 401 && $attempt === 1) {
                $this->oauth->flushToken();
                $token = $this->oauth->token();
                $headers = $this->buildHeaders($token);

                continue;
            }

            // Retry on 429 rate limits (bounded sleep) or 5xx on safe/idempotent requests (GET/PUT).
            $isTransient = $result['status'] === 429
                || ($result['status'] >= 500 && in_array(strtoupper($method), ['GET', 'PUT'], true));

            if ($isTransient && $attempt <= $maxRetries) {
                $retryAfter = (int) ($result['headers']['Retry-After'] ?? $result['headers']['retry-after'] ?? 0);
                if (! app()->runningUnitTests()) {
                    $delayMs = $retryAfter > 0 ? min(5000, $retryAfter * 1000) : (250 * (2 ** ($attempt - 1)));
                    usleep($delayMs * 1000);
                }

                continue;
            }

            break;
        } while ($attempt <= ($maxRetries + 1));

        $decoded = json_decode($result['body'], true);
        if (! is_array($decoded)) {
            $decoded = [];
        }

        $this->recordSyncLog($method, $resource, $result['status'], $body, $decoded, $result['status'] < 400);

        if ($result['status'] >= 400) {
            Log::warning('SATUSEHAT FHIR request failed', [
                'resource' => $resource,
                'method' => $method,
                'status' => $result['status'],
            ]);

            throw new HttpException($result['status'], $result['body']);
        }

        return $decoded;
    }

    private function buildHeaders(string $token): array
    {
        return [
            "Authorization: Bearer {$token}",
            'Content-Type: application/json',
            'Accept: application/json',
        ];
    }

    private function recordSyncLog(
        string $method,
        string $resource,
        int $status,
        ?array $requestPayload,
        array $responsePayload,
        bool $ok,
    ): void {
        try {
            $resourceType = explode('/', trim($resource, '/'))[0] ?: $resource;
            $externalId = $responsePayload['id'] ?? null;

            $storeRetryPayload = ! $ok
                && $requestPayload !== null
                && in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true);

            IntegrationSyncLog::create([
                'target' => 'SATUSEHAT',
                'resource_type' => $resourceType,
                'local_reference_type' => $requestPayload['resourceType'] ?? $resourceType,
                'local_reference_id' => $requestPayload['identifier'][0]['value'] ?? ($requestPayload['subject']['reference'] ?? null),
                'external_id' => is_string($externalId) ? $externalId : null,
                'status' => $ok ? 'success' : 'failed',
                'attempts' => 1,
                'http_status' => $status,
                'error_message' => $ok ? null : ($responsePayload['issue'][0]['details']['text'] ?? "HTTP {$status}"),
                'payload_summary' => [
                    'request' => $requestPayload !== null ? PiiRedactor::redact($requestPayload) : null,
                    'response' => $responsePayload !== [] ? PiiRedactor::redact($responsePayload) : null,
                ],
                'retry_payload' => $storeRetryPayload ? $requestPayload : null,
                'last_attempted_at' => now(),
                'synced_at' => $ok ? now() : null,
            ]);
        } catch (Throwable) {
            // Do not fail FHIR call if integration log table is unavailable in unit tests.
        }
    }
}
