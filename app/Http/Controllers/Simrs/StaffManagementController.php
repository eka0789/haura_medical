<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class StaffManagementController extends Controller
{
    private const STAFF_ROLES = [
        'superadmin',
        'admin_rs',
        'dokter',
        'perawat',
        'pendaftaran',
        'farmasi',
        'penunjang',
        'kasir',
        'akuntansi',
        'manajemen',
        'bpjs',
    ];

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $roleFilter = trim((string) $request->query('role', ''));

        $staff = User::query()
            ->with('roles:id,name')
            ->whereHas('roles', fn ($qr) => $qr->whereIn('name', self::STAFF_ROLES))
            ->when($q !== '', fn ($qr) => $qr->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('employee_id', 'like', "%{$q}%")
                    ->orWhere('unit', 'like', "%{$q}%");
            }))
            ->when($roleFilter !== '', fn ($qr) => $qr->whereHas('roles', fn ($r) => $r->where('name', $roleFilter)))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'employee_id', 'unit', 'is_active', 'must_change_password', 'created_at']);

        $roles = Role::query()
            ->whereIn('name', self::STAFF_ROLES)
            ->orderBy('name')
            ->pluck('name');

        return Inertia::render('Simrs/StaffManagement', [
            'filters' => ['q' => $q, 'role' => $roleFilter],
            'staff' => $staff->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'employee_id' => $u->employee_id,
                'unit' => $u->unit,
                'is_active' => (bool) $u->is_active,
                'must_change_password' => (bool) $u->must_change_password,
                'role' => $u->roles->first()?->name ?? '-',
                'created_at' => $u->created_at?->toIso8601String(),
            ]),
            'availableRoles' => $roles,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:180', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'employee_id' => ['nullable', 'string', 'max:40', 'unique:users,employee_id'],
            'unit' => ['nullable', 'string', 'max:80'],
            'role' => ['required', Rule::in(self::STAFF_ROLES)],
            'password' => ['required', 'string', 'min:8', 'max:100'],
        ]);

        if ($validated['role'] === 'superadmin' && ! $request->user()?->hasRole('superadmin')) {
            abort(403, 'Hanya Pengelola Sistem yang dapat membuat akun pengelola sistem.');
        }

        $staff = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => strtolower(trim($validated['email'])),
                'phone' => $validated['phone'] ?? null,
                'employee_id' => $validated['employee_id'] ?? null,
                'unit' => $validated['unit'] ?? null,
                'password' => bcrypt($validated['password']),
                'is_active' => true,
                'must_change_password' => true,
            ]);
            $user->forceFill(['subscription_ends_at' => now()->addYears(5)])->save();
            $user->assignRole($validated['role']);

            return $user;
        });

        AuditTrailService::record(
            'simrs.staff.created',
            'staff_management',
            User::class,
            $staff->id,
            null,
            ['email' => $staff->email, 'role' => $validated['role'], 'unit' => $staff->unit],
            null,
            $request
        );

        return back()->with('success', "Akun staf {$staff->name} ({$validated['role']}) berhasil dibuat.");
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', Rule::in(self::STAFF_ROLES)],
            'unit' => ['nullable', 'string', 'max:80'],
        ]);

        if ($user->id === $request->user()?->id && $validated['role'] !== $user->roles->first()?->name) {
            return back()->withErrors(['error' => 'Anda tidak diperbolehkan menurunkan peran akun Anda sendiri.']);
        }

        if (($validated['role'] === 'superadmin' || $user->hasRole('superadmin')) && ! $request->user()?->hasRole('superadmin')) {
            abort(403, 'Hanya Pengelola Sistem yang dapat mengubah peran tingkat platform.');
        }

        if ($user->hasRole('superadmin') && $validated['role'] !== 'superadmin' && User::role('superadmin')->count() <= 1) {
            return back()->withErrors(['error' => 'Sistem wajib menyisakan minimal 1 pengelola utama aktif.']);
        }

        $oldRole = $user->roles->first()?->name;
        $user->syncRoles([$validated['role']]);
        if (array_key_exists('unit', $validated)) {
            $user->update(['unit' => $validated['unit']]);
        }

        AuditTrailService::record(
            'simrs.staff.role_updated',
            'staff_management',
            User::class,
            $user->id,
            ['role' => $oldRole],
            ['role' => $validated['role'], 'unit' => $user->unit],
            null,
            $request
        );

        return back()->with('success', "Peran staf {$user->name} diperbarui menjadi {$validated['role']}.");
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()?->id) {
            return back()->withErrors(['error' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        if ($user->hasRole('superadmin') && ! $request->user()?->hasRole('superadmin')) {
            abort(403, 'Tidak diizinkan menonaktifkan akun Pengelola Sistem.');
        }

        if ($user->hasRole('superadmin') && $user->is_active && User::role('superadmin')->where('is_active', true)->count() <= 1) {
            return back()->withErrors(['error' => 'Tidak dapat menonaktifkan satu-satunya pengelola utama yang aktif.']);
        }

        $newState = ! (bool) $user->is_active;
        $user->update(['is_active' => $newState]);

        if (! $newState) {
            $user->tokens()->delete();
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        }

        AuditTrailService::record(
            $newState ? 'simrs.staff.activated' : 'simrs.staff.deactivated',
            'staff_management',
            User::class,
            $user->id,
            ['is_active' => ! $newState],
            ['is_active' => $newState],
            null,
            $request
        );

        return back()->with('success', $newState ? "Akun {$user->name} diaktifkan kembali." : "Akun {$user->name} dinonaktifkan & seluruh sesi API dicabut.");
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:100'],
        ]);

        if ($user->hasRole('superadmin') && ! $request->user()?->hasRole('superadmin')) {
            abort(403, 'Tidak diizinkan mereset sandi Pengelola Sistem.');
        }

        $user->update([
            'password' => bcrypt($validated['password']),
            'must_change_password' => true,
        ]);
        $user->tokens()->delete();

        AuditTrailService::record(
            'simrs.staff.password_reset',
            'staff_management',
            User::class,
            $user->id,
            null,
            ['must_change_password' => true, 'tokens_revoked' => true],
            null,
            $request
        );

        return back()->with('success', "Kata sandi {$user->name} telah direset dan token API lama dicabut.");
    }
}
