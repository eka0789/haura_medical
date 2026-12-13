<?php

namespace App\SatuSehat\Contracts;

interface TokenStoreInterface
{
    /**
     * Retrieve the cached token record, or null if expired/missing.
     *
     * @return array{token: string, expires_at: int}|null
     */
    public function get(?string $env = null): ?array;

    /**
     * Persist a new token with its lifetime in seconds.
     */
    public function put(string $token, int $expiresIn, ?string $env = null): void;

    /**
     * Delete the stored token, forcing a fresh fetch.
     */
    public function flush(?string $env = null): void;
}
