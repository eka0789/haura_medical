<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureKioskOrApiAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $rawToken = $request->bearerToken() ?: $request->header('X-API-KEY');
        if ($rawToken) {
            $accessToken = PersonalAccessToken::findToken($rawToken);
            if (EnsureClientApiKey::isTokenValid($accessToken) && $accessToken->tokenable) {
                $user = $accessToken->tokenable;
                $request->setUserResolver(fn () => $user);
                auth()->setUser($user);

                return $next($request);
            }
        } elseif ($request->user()) {
            return $next($request);
        }

        $kioskHeader = (string) $request->header('X-KIOSK-TOKEN', '');
        $expectedToken = self::expectedKioskToken();
        if ($kioskHeader !== '' && $expectedToken !== '' && hash_equals($expectedToken, $kioskHeader)) {
            return $next($request);
        }

        $kioskSession = (string) $request->header('X-KIOSK-SESSION', '');
        if ($kioskSession !== '' && self::verifyEphemeralKioskToken($kioskSession, $request)) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'Autentikasi perangkat Kiosk atau API Key diperlukan.',
        ], 401);
    }

    public static function expectedKioskToken(): string
    {
        return (string) config('app.kiosk_token', '');
    }

    public static function issueEphemeralKioskToken(Request $request, int $ttlSeconds = 900): string
    {
        $exp = time() + max(60, $ttlSeconds);
        $ipHash = substr(hash('sha256', (string) $request->ip()), 0, 16);
        $payload = rtrim(strtr(base64_encode("{$exp}|{$ipHash}"), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $payload, self::signingKey());

        return "{$payload}.{$sig}";
    }

    public static function verifyEphemeralKioskToken(string $token, Request $request): bool
    {
        $parts = explode('.', trim($token), 2);
        if (count($parts) !== 2) {
            return false;
        }

        [$payload, $sig] = $parts;
        if ($payload === '' || $sig === '') {
            return false;
        }

        $expectedSig = hash_hmac('sha256', $payload, self::signingKey());
        if (! hash_equals($expectedSig, $sig)) {
            return false;
        }

        $padded = str_pad(strtr($payload, '-_', '+/'), strlen($payload) + (4 - strlen($payload) % 4) % 4, '=');
        $decoded = base64_decode($padded, true);
        if ($decoded === false || ! str_contains($decoded, '|')) {
            return false;
        }

        [$expStr, $ipHash] = explode('|', $decoded, 2);
        if (! ctype_digit($expStr) || (int) $expStr < time()) {
            return false;
        }

        $currentIpHash = substr(hash('sha256', (string) $request->ip()), 0, 16);

        return hash_equals($ipHash, $currentIpHash);
    }

    private static function signingKey(): string
    {
        $appKey = (string) config('app.key', '');

        return 'kiosk-ephemeral:'.($appKey !== '' ? $appKey : 'simrs-local-kiosk');
    }
}
