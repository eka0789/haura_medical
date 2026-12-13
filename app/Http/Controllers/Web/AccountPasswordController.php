<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class AccountPasswordController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('Auth/ChangePassword', [
            'mustChange' => (bool) $request->user()?->must_change_password,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed', 'different:current_password'],
        ]);

        $user = $request->user();
        if (! $user || ! Hash::check($validated['current_password'], (string) $user->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi saat ini tidak sesuai.']);
        }

        $user->update([
            'password' => bcrypt($validated['password']),
            'must_change_password' => false,
        ]);

        AuditTrailService::record(
            'auth.password_changed',
            'auth',
            User::class,
            $user->id,
            ['must_change_password' => true],
            ['must_change_password' => false],
            null,
            $request
        );

        return redirect()->route('admin.home')->with('success', 'Kata sandi berhasil diperbarui.');
    }
}
