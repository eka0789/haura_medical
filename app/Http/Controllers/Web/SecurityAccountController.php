<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use App\Services\Security\TotpService;
use App\Support\Security\SvgBarcodeGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SecurityAccountController extends Controller
{
    public function __construct(
        private readonly TotpService $totp
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $pendingSecret = $request->session()->get('pending_2fa_secret');
        $pendingRecovery = $request->session()->get('pending_2fa_recovery_codes', []);

        $qrSvg = null;
        $otpUri = null;
        if ($pendingSecret) {
            $otpUri = $this->totp->provisioningUri(config('app.name', 'HAURA MEDICAL'), $user->email, $pendingSecret);
            $qrSvg = SvgBarcodeGenerator::qrMatrixSvg($otpUri, 128);
        }

        $activeSessions = [];
        if (Schema::hasTable('sessions')) {
            $currentId = $request->session()->getId();
            $activeSessions = DB::table('sessions')
                ->where('user_id', $user->id)
                ->orderByDesc('last_activity')
                ->limit(15)
                ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
                ->map(fn ($s) => [
                    'id' => substr((string) $s->id, 0, 12).'...',
                    'is_current' => $s->id === $currentId,
                    'ip_address' => $s->ip_address ?: '-',
                    'user_agent' => substr((string) ($s->user_agent ?? ''), 0, 80),
                    'last_active' => date('d M Y H:i', (int) $s->last_activity).' WIB',
                ])
                ->values()
                ->all();
        }

        return Inertia::render('Auth/SecuritySettings', [
            'twoFactorEnabled' => $user->hasTwoFactorEnabled(),
            'twoFactorConfirmedAt' => $user->two_factor_confirmed_at?->format('d M Y H:i'),
            'pendingSecret' => $pendingSecret,
            'pendingRecoveryCodes' => $pendingRecovery,
            'otpUri' => $otpUri,
            'qrSvg' => $qrSvg,
            'activeSessions' => $activeSessions,
        ]);
    }

    public function prepareTwoFactor(Request $request): RedirectResponse
    {
        $secret = $this->totp->generateSecret(16);
        $recoveryCodes = $this->totp->generateRecoveryCodes(8);

        $request->session()->put('pending_2fa_secret', $secret);
        $request->session()->put('pending_2fa_recovery_codes', $recoveryCodes);

        return back()->with('success', 'Kunci TOTP 2FA dibuat. Pindai/masukkan ke aplikasi Authenticator lalu verifikasi kode 6 digit.');
    }

    public function confirmTwoFactor(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:16'],
        ]);

        $secret = (string) $request->session()->get('pending_2fa_secret', '');
        $recovery = (array) $request->session()->get('pending_2fa_recovery_codes', []);

        if ($secret === '') {
            throw ValidationException::withMessages(['code' => 'Sesi pengaturan 2FA kedaluwarsa. Klik Siapkan 2FA lagi.']);
        }

        if (! $this->totp->verifyCode($secret, $validated['code'])) {
            throw ValidationException::withMessages(['code' => 'Kode verifikasi TOTP 6 digit tidak valid.']);
        }

        $user = $request->user();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $recovery,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $request->session()->forget(['pending_2fa_secret', 'pending_2fa_recovery_codes']);

        AuditTrailService::record('auth.2fa_enabled', 'security', User::class, $user->id, null, ['2fa' => true], null, $request, $user);

        return back()->with('success', 'Autentikasi Dua Faktor (2FA TOTP) berhasil diaktifkan.');
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        $user = $request->user();
        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Kata sandi saat ini tidak cocok.']);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        AuditTrailService::record('auth.2fa_disabled', 'security', User::class, $user->id, null, ['2fa' => false], null, $request, $user);

        return back()->with('success', 'Autentikasi Dua Faktor (2FA) telah dinonaktifkan.');
    }

    public function revokeOtherSessions(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        $user = $request->user();
        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Kata sandi saat ini tidak cocok.']);
        }

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        AuditTrailService::record('auth.sessions_revoked', 'security', User::class, $user->id, null, ['other_sessions_revoked' => true], null, $request, $user);

        return back()->with('success', 'Seluruh sesi perangkat lain telah dikeluarkan.');
    }
}
