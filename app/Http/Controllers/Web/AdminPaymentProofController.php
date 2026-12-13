<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PaymentProof;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class AdminPaymentProofController extends Controller
{
    private function authorizeSuperadmin(Request $request): void
    {
        abort_unless($request->user() && $request->user()->hasRole('superadmin'), 403, 'Akses khusus Superadmin.');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'proof_image' => [
                'required',
                'file',
                'image',
                'mimes:jpeg,png,jpg,webp',
                'max:5120',
            ],
            'plan_name' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'integer', 'min:0'],
            'bank_source' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'auto_approve' => ['nullable', 'boolean'],
            'extend_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ], [
            'proof_image.required' => 'File bukti transfer wajib diunggah.',
            'proof_image.image' => 'File harus berupa gambar (JPG, JPEG, PNG, WEBP). File dokumen/format lain tidak diperbolehkan.',
            'proof_image.mimes' => 'Hanya format gambar JPG, JPEG, PNG, dan WEBP yang diperbolehkan.',
            'proof_image.max' => 'Ukuran gambar maksimal 5 MB.',
        ]);

        $file = $request->file('proof_image');
        $storedPath = $file->store(PaymentProof::DIRECTORY, PaymentProof::DISK);
        $isAutoApprove = ! empty($validated['auto_approve']);
        $extendDays = (int) ($validated['extend_days'] ?? 30);

        try {
            [$proof, $targetUser] = DB::transaction(function () use ($validated, $storedPath, $file, $isAutoApprove, $extendDays, $request) {
                $targetUser = User::query()->lockForUpdate()->findOrFail($validated['user_id']);

                $proof = PaymentProof::create([
                    'user_id' => $targetUser->id,
                    'plan_name' => $validated['plan_name'],
                    'amount' => $validated['amount'],
                    'proof_image' => $storedPath,
                    'original_filename' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType(),
                    'file_size_bytes' => $file->getSize(),
                    'bank_source' => $validated['bank_source'] ?? null,
                    'notes' => $validated['notes'] ?? 'Diunggah oleh Superadmin',
                    'status' => $isAutoApprove ? 'approved' : 'pending',
                    'uploaded_by_role' => 'admin',
                    'verified_at' => $isAutoApprove ? now() : null,
                    'verified_by' => $isAutoApprove ? $request->user()->id : null,
                ]);

                if ($isAutoApprove) {
                    $base = ($targetUser->subscription_ends_at && $targetUser->subscription_ends_at->isFuture())
                        ? $targetUser->subscription_ends_at
                        : now();
                    $targetUser->subscription_ends_at = $base->copy()->addDays($extendDays);
                    $targetUser->save();
                }

                return [$proof, $targetUser];
            });
        } catch (Throwable $e) {
            Storage::disk(PaymentProof::DISK)->delete($storedPath);
            throw $e;
        }

        AuditTrailService::record('payment_proof.admin_created', 'billing_saas', PaymentProof::class, $proof->id, null, [
            'user_id' => $targetUser->id,
            'auto_approve' => $isAutoApprove,
            'extend_days' => $extendDays,
        ], null, $request);

        if ($isAutoApprove) {
            return back()->with('success', "Bukti transfer {$targetUser->name} berhasil diunggah & langsung disetujui. Masa aktif diperpanjang {$extendDays} hari.");
        }

        return back()->with('success', "Bukti transfer {$targetUser->name} berhasil disimpan.");
    }

    public function approve(Request $request, PaymentProof $paymentProof): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'admin_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $days = (int) ($validated['days'] ?? 30);
        $adminNotes = $validated['admin_notes'] ?? 'Diverifikasi dan disetujui Superadmin';

        $user = DB::transaction(function () use ($paymentProof, $days, $adminNotes, $request) {
            $lockedProof = PaymentProof::query()->lockForUpdate()->findOrFail($paymentProof->id);
            abort_if($lockedProof->status === 'approved', 422, 'Bukti pembayaran ini sudah disetujui sebelumnya.');

            $updated = PaymentProof::where('id', $lockedProof->id)
                ->where('status', '!=', 'approved')
                ->update([
                    'status' => 'approved',
                    'verified_at' => now(),
                    'verified_by' => $request->user()->id,
                    'admin_notes' => $adminNotes,
                ]);

            abort_if($updated === 0, 422, 'Bukti pembayaran ini sudah disetujui sebelumnya.');

            $user = User::query()->lockForUpdate()->find($lockedProof->user_id);
            abort_if(! $user, 404, 'Akun pengguna bukti pembayaran tidak ditemukan.');

            $base = ($user->subscription_ends_at && $user->subscription_ends_at->isFuture())
                ? $user->subscription_ends_at
                : now();
            $user->subscription_ends_at = $base->copy()->addDays($days);
            $user->save();

            return $user;
        });

        AuditTrailService::record('payment_proof.approved', 'billing_saas', PaymentProof::class, $paymentProof->id, null, [
            'user_id' => $user->id,
            'days' => $days,
            'subscription_ends_at' => $user->subscription_ends_at?->toIso8601String(),
        ], $adminNotes, $request);

        return back()->with('success', "Pembayaran {$user->name} disetujui. Langganan aktif hingga {$user->subscription_ends_at->format('d M Y')}.");
    }

    public function reject(Request $request, PaymentProof $paymentProof): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $adminNotes = $validated['admin_notes'] ?? 'Bukti pembayaran tidak sesuai atau tidak valid.';

        $paymentProof->update([
            'status' => 'rejected',
            'verified_at' => now(),
            'verified_by' => $request->user()->id,
            'admin_notes' => $adminNotes,
        ]);

        AuditTrailService::record('payment_proof.rejected', 'billing_saas', PaymentProof::class, $paymentProof->id, null, [
            'status' => 'rejected',
        ], $adminNotes, $request);

        $clientName = $paymentProof->user?->name ?? 'Klien Dihapus';

        return back()->with('success', "Bukti transfer {$clientName} ditolak.");
    }

    public function destroy(Request $request, PaymentProof $paymentProof): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        $id = $paymentProof->id;
        if ($paymentProof->proof_image) {
            Storage::disk(PaymentProof::DISK)->delete($paymentProof->proof_image);
        }

        $paymentProof->delete();

        AuditTrailService::record('payment_proof.deleted', 'billing_saas', PaymentProof::class, $id, null, null, null, $request);

        return back()->with('success', 'Data bukti transfer berhasil dihapus.');
    }
}
