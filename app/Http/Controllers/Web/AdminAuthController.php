<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class AdminAuthController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'trialLimit' => (int) SiteSetting::get('pricing_trial_limit', 50),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, (bool) $request->boolean('remember', false))) {
            AuditTrailService::record('auth.login_failed', 'auth', User::class, null, null, ['email' => $credentials['email']], null, $request);

            throw ValidationException::withMessages([
                'email' => 'Email atau password tidak valid.',
            ]);
        }

        $request->session()->regenerate();

        $user = $request->user();

        if ($user && $user->is_active === false) {
            AuditTrailService::record('auth.login_blocked_inactive', 'auth', User::class, $user->id, null, ['email' => $user->email], null, $request);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Akun staf ini sedang dinonaktifkan oleh pengelola RS. Hubungi Admin RS.',
            ]);
        }

        $isExpired = $user && $user->subscription_ends_at && $user->subscription_ends_at->isPast();

        if ($isExpired && ! $user->hasRole('superadmin') && ! $user->hasAnyRole(['admin_rs', 'dokter', 'perawat', 'pendaftaran', 'farmasi', 'kasir', 'akuntansi', 'manajemen', 'penunjang'])) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Masa aktif langganan bulanan Anda telah berakhir. Silakan hubungi kami via WhatsApp untuk perpanjangan.',
            ]);
        }

        $isAllowed = $user && (
            $user->hasRole('superadmin')
            || $user->hasAnyRole(['admin_rs', 'dokter', 'perawat', 'pendaftaran', 'farmasi', 'kasir', 'akuntansi', 'manajemen', 'penunjang'])
            || $user->hasActiveSubscription()
            || $user->hasRole('demo')
            || $user->hasRole('client')
        );

        if (! $isAllowed) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Akun Anda tidak memiliki lisensi atau masa aktif langganan yang valid.',
            ]);
        }

        AuditTrailService::record('auth.login', 'auth', User::class, $user->id, null, ['email' => $user->email], null, $request);

        if ($user->hasRole('superadmin')) {
            return redirect()->route('admin.clients');
        }

        if ($user->hasAnyRole(['admin_rs', 'dokter', 'perawat', 'pendaftaran', 'farmasi', 'kasir', 'akuntansi', 'manajemen', 'penunjang'])) {
            return redirect()->route('simrs.dashboard');
        }

        if ($user->hasRole('client')) {
            return redirect()->route('client.dashboard');
        }

        return redirect()->route('admin.bpjs-tester');
    }

    public function demoLogin(Request $request): RedirectResponse
    {
        abort_if(app()->isProduction() || config('app.standalone'), 403, 'Demo login dinonaktifkan di lingkungan produksi/standalone.');

        $demoUser = User::firstOrCreate(
            ['email' => 'demo@simrs.local'],
            [
                'name' => 'Pengguna Uji Coba (Demo)',
                'password' => bcrypt('password'),
            ]
        );

        if (! $demoUser->hasRole('demo')) {
            Role::firstOrCreate(['name' => 'demo']);
            $demoUser->assignRole('demo');
        }

        Auth::login($demoUser);
        $request->session()->regenerate();

        AuditTrailService::record('auth.demo_login', 'auth', User::class, $demoUser->id, null, ['email' => $demoUser->email], null, $request);

        return redirect()->route('admin.bpjs-tester');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        AuditTrailService::record('auth.logout', 'auth', User::class, $user?->id, null, null, null, $request);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
