<?php

namespace App\SatuSehat\Support;

use App\Models\SatuSehatToken;
use App\SatuSehat\Contracts\TokenStoreInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Stores SATUSEHAT OAuth2 access tokens both in the encrypted `satusehat_tokens`
 * database table (`created_at_token` + `expired` TTL seconds) and short-lived cache.
 */
class TokenStore implements TokenStoreInterface
{
    public function __construct(private readonly ?Config $config = null) {}

    public function get(?string $env = null): ?array
    {
        $normalized = $this->resolveEnv($env);

        try {
            $record = SatuSehatToken::query()
                ->where('environment', $normalized)
                ->latest('id')
                ->first();

            if ($record && $record->token && $record->created_at_token && (int) $record->expired > 0) {
                $expiresAt = Carbon::parse($record->created_at_token)->addSeconds((int) $record->expired);
                if (Carbon::now()->addMinutes(5)->lt($expiresAt)) {
                    return [
                        'token' => $record->token,
                        'expires_at' => $expiresAt->timestamp,
                    ];
                }
            }
        } catch (Throwable) {
            // Fall back to cache store if DB table is not available in isolated unit tests.
        }

        $cached = Cache::get($this->cacheKey($normalized));

        if (is_array($cached) && ! empty($cached['token']) && (int) ($cached['expires_at'] ?? 0) > time()) {
            return $cached;
        }

        return null;
    }

    public function put(string $token, int $expiresIn, ?string $env = null): void
    {
        $normalized = $this->resolveEnv($env);
        $ttl = max(60, $expiresIn);
        $expiresAt = Carbon::now()->addSeconds($ttl);

        Cache::put(
            $this->cacheKey($normalized),
            ['token' => $token, 'expires_at' => $expiresAt->timestamp],
            max(30, $ttl - 60)
        );

        try {
            SatuSehatToken::updateOrCreate(
                ['environment' => $normalized],
                [
                    'token' => $token,
                    'created_at_token' => now(),
                    'expired' => $ttl,
                ]
            );
        } catch (Throwable) {
            // Ignore DB persistence failure when running without DB (cache already populated).
        }
    }

    public function flush(?string $env = null): void
    {
        $normalized = $this->resolveEnv($env);
        Cache::forget($this->cacheKey($normalized));

        try {
            SatuSehatToken::query()->where('environment', $normalized)->delete();
        } catch (Throwable) {
            // Ignore DB deletion failure when running without DB.
        }
    }

    private function resolveEnv(?string $env): string
    {
        return strtoupper($env ?? $this->config?->env() ?? config('services.satusehat.env') ?? config('satusehat.env', 'DEV'));
    }

    private function cacheKey(string $env): string
    {
        return 'satusehat_token_'.strtolower($env);
    }
}
