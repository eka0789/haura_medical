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
        if ($request->user()) {
            return $next($request);
        }

        $rawToken = $request->bearerToken() ?: $request->header('X-API-KEY');
        if ($rawToken) {
            $accessToken = PersonalAccessToken::findToken($rawToken);
            if ($accessToken && $accessToken->tokenable) {
                $request->setUserResolver(fn () => $accessToken->tokenable);

                return $next($request);
            }
        }

        $kioskHeader = (string) $request->header('X-KIOSK-TOKEN', '');
        $expectedToken = self::expectedKioskToken();

        if ($kioskHeader !== '' && $expectedToken !== '' && hash_equals($expectedToken, $kioskHeader)) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'Autentikasi perangkat Kiosk atau API Key diperlukan.',
        ], 401);
    }

    public static function expectedKioskToken(): string
    {
        $configured = (string) config('app.kiosk_token', '');
        if ($configured !== '') {
            return $configured;
        }

        $appKey = (string) config('app.key', '');

        return hash_hmac('sha256', 'simrs-apm-kiosk-device', $appKey !== '' ? $appKey : 'simrs-local-kiosk');
    }
}
