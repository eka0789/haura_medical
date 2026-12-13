<?php

namespace App\SatuSehat\Auth;

use App\SatuSehat\Contracts\HttpClientInterface;
use App\SatuSehat\Contracts\TokenStoreInterface;
use App\SatuSehat\Support\Config;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class OAuth2Client
{
    public function __construct(
        private readonly Config $config,
        private readonly HttpClientInterface $http,
        private readonly TokenStoreInterface $store,
    ) {}

    public function token(?string $overrideEnv = null): string
    {
        $env = strtoupper($overrideEnv ?? $this->config->env());
        $cached = $this->store->get($env);

        if (is_array($cached) && ! empty($cached['token'])) {
            return (string) $cached['token'];
        }

        $lock = Cache::lock('satusehat_oauth_lock_'.strtolower($env), 10);

        return $lock->block(5, function () use ($env) {
            $cachedAfterLock = $this->store->get($env);
            if (is_array($cachedAfterLock) && ! empty($cachedAfterLock['token'])) {
                return (string) $cachedAfterLock['token'];
            }

            return $this->fetchNewToken($env);
        });
    }

    /**
     * Legacy compatibility alias used by controllers expecting structured token metadata.
     */
    public function getValidToken(?string $overrideEnv = null): array
    {
        $env = strtoupper($overrideEnv ?? $this->config->env());
        $creds = $this->config->credentials($env);

        return [
            'token' => $this->token($env),
            'organization_id' => $creds['org_id'],
            'base_url' => $creds['fhir_url'],
            'environment' => $env,
        ];
    }

    public function flushToken(?string $overrideEnv = null): void
    {
        $this->store->flush($overrideEnv ?? $this->config->env());
    }

    public function environment(): string
    {
        return $this->config->env();
    }

    public function orgId(?string $overrideEnv = null): string
    {
        return (string) $this->config->credentials($overrideEnv)['org_id'];
    }

    public function fhirUrl(?string $overrideEnv = null): string
    {
        return (string) $this->config->credentials($overrideEnv)['fhir_url'];
    }

    private function fetchNewToken(string $env): string
    {
        $creds = $this->config->credentials($env);
        $url = rtrim($creds['auth_url'], '/').'/accesstoken?grant_type=client_credentials';

        $body = http_build_query([
            'client_id' => $creds['client_id'],
            'client_secret' => $creds['client_secret'],
        ]);

        $response = $this->http->request(
            'POST',
            $url,
            ['Content-Type: application/x-www-form-urlencoded'],
            $body
        );

        $data = json_decode($response['body'], true);
        if (! is_array($data)) {
            $data = [];
        }

        if ($response['status'] >= 400 || empty($data['access_token'])) {
            $errorMsg = $data['issue'][0]['details']['text']
                ?? $data['Error']
                ?? $data['error_description']
                ?? $response['body'];

            throw new RuntimeException(
                "Satu Sehat OAuth2 error (HTTP {$response['status']}): {$errorMsg}"
            );
        }

        $ttl = (int) ($data['expires_in'] ?? 1440);
        $this->store->put((string) $data['access_token'], max(60, $ttl), $env);

        return (string) $data['access_token'];
    }
}
