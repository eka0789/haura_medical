<?php

namespace App\SatuSehat\Support;

use RuntimeException;

class Config
{
    public function __construct(private readonly array $config = []) {}

    public function env(): string
    {
        $configured = config('services.satusehat.env');

        if (! empty($configured)) {
            return strtoupper((string) $configured);
        }

        return strtoupper((string) (config('satusehat.env') ?? $this->config['env'] ?? 'DEV'));
    }

    public function credentials(?string $overrideEnv = null, bool $requireBpjsOrgId = false): array
    {
        $envKey = strtolower($overrideEnv ?? $this->env());
        if (! in_array($envKey, ['dev', 'stg', 'prod'], true)) {
            $envKey = 'dev';
        }

        $liveBlock = config("satusehat.{$envKey}", $this->config[$envKey] ?? []);
        $legacyMap = [
            'auth_url' => config("services.satusehat.auth_{$envKey}"),
            'fhir_url' => config("services.satusehat.fhir_{$envKey}"),
            'client_id' => config("services.satusehat.client_id_{$envKey}"),
            'client_secret' => config("services.satusehat.client_secret_{$envKey}"),
            'org_id' => config("services.satusehat.org_id_{$envKey}"),
            'bpjs_org_id' => config("services.satusehat.bpjs_org_id_{$envKey}"),
        ];

        $data = [];
        foreach (['auth_url', 'fhir_url', 'client_id', 'client_secret', 'org_id', 'bpjs_org_id'] as $key) {
            $data[$key] = ! empty($legacyMap[$key]) ? $legacyMap[$key] : ($liveBlock[$key] ?? null);
        }

        foreach (['auth_url', 'fhir_url', 'client_id', 'client_secret', 'org_id'] as $key) {
            if (empty($data[$key])) {
                throw new RuntimeException(
                    "Satu Sehat config [{$envKey}.{$key}] is missing or empty. Check your .env file."
                );
            }
        }

        if ($requireBpjsOrgId && empty($data['bpjs_org_id'])) {
            throw new RuntimeException(
                "Satu Sehat config [{$envKey}.bpjs_org_id] is missing or empty. Check your .env file."
            );
        }

        return $data;
    }

    public function orgId(): string
    {
        return (string) $this->credentials()['org_id'];
    }

    public function bpjsOrgId(): string
    {
        return (string) $this->credentials(requireBpjsOrgId: true)['bpjs_org_id'];
    }

    public function httpOptions(): array
    {
        return [
            'timeout' => (int) config('satusehat.http.timeout', 20),
            'connect_timeout' => (int) config('satusehat.http.connect_timeout', 5),
            'verify_ssl' => (bool) config('satusehat.http.verify_ssl', true),
            'max_retries' => (int) config('satusehat.http.max_retries', 2),
        ];
    }
}
