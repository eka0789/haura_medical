<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\GatewayLog;
use App\Models\PaymentProof;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class AdminClientController extends Controller
{
    private function authorizeSuperadmin(Request $request): void
    {
        abort_unless($request->user() && $request->user()->hasRole('superadmin'), 403, 'Akses khusus Superadmin.');
    }

    public function index(Request $request): Response
    {
        $this->authorizeSuperadmin($request);

        $search = $request->input('search');
        $status = $request->input('status', 'all');

        $query = User::with('tokens')
            ->whereDoesntHave('roles', function ($q) {
                $q->where('name', 'superadmin');
            });

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $now = now();
        if ($status === 'active') {
            $query->whereNotNull('subscription_ends_at')->where('subscription_ends_at', '>', $now);
        } elseif ($status === 'trial') {
            $query->whereNull('subscription_ends_at');
        } elseif ($status === 'expired') {
            $query->whereNotNull('subscription_ends_at')->where('subscription_ends_at', '<=', $now);
        }

        $clients = $query->latest()->limit(200)->get();

        $today = now()->format('Y-m-d');
        $startOfToday = now()->startOfDay();
        $trialLimit = (int) SiteSetting::get('pricing_trial_limit', 50);

        $dbUsagePerUser = GatewayLog::where('created_at', '>=', $startOfToday)
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->selectRaw('user_id, count(*) as total')
            ->pluck('total', 'user_id');

        $totalGatewayRequestsToday = GatewayLog::where('created_at', '>=', $startOfToday)->count();

        $clientItems = $clients->map(function (User $client) use ($today, $dbUsagePerUser, $trialLimit) {
            $cachedUsage = (int) Cache::get("client_req_{$client->id}_{$today}", 0);
            $dbUsage = (int) ($dbUsagePerUser[$client->id] ?? 0);
            $todayUsage = max($cachedUsage, $dbUsage);

            $isSubscribed = $client->subscription_ends_at && $client->subscription_ends_at->isFuture();
            $isExpired = $client->subscription_ends_at && $client->subscription_ends_at->isPast();

            $daysLeft = $isSubscribed ? now()->diffInDays($client->subscription_ends_at, false) : 0;

            $displayName = $client->name;
            if ($client->hasRole('demo') || $client->email === 'demo@simrs.local') {
                $displayName = "Pengguna Uji Coba (Demo {$trialLimit} Req/Hari)";
            }

            return [
                'id' => $client->id,
                'name' => $displayName,
                'email' => $client->email,
                'phone' => $client->phone,
                'subscription_ends_at' => $client->subscription_ends_at?->format('d M Y H:i'),
                'subscription_status' => $isSubscribed ? 'active' : ($isExpired ? 'expired' : 'trial'),
                'days_left' => $daysLeft,
                'tokens_count' => $client->tokens->count(),
                'latest_token_name' => $client->tokens->first()?->name,
                'latest_token_created_at' => $client->tokens->first()?->created_at?->format('d M Y H:i'),
                'today_usage' => $todayUsage,
                'quota_limit' => $trialLimit,
                'created_at' => $client->created_at->format('d M Y'),
            ];
        });

        $totalClients = User::whereDoesntHave('roles', fn ($q) => $q->where('name', 'superadmin'))->count();
        $activeSubscribersCount = User::whereDoesntHave('roles', fn ($q) => $q->where('name', 'superadmin'))
            ->whereNotNull('subscription_ends_at')->where('subscription_ends_at', '>', $now)->count();
        $trialCount = User::whereDoesntHave('roles', fn ($q) => $q->where('name', 'superadmin'))
            ->whereNull('subscription_ends_at')->count();
        $expiredCount = User::whereDoesntHave('roles', fn ($q) => $q->where('name', 'superadmin'))
            ->whereNotNull('subscription_ends_at')->where('subscription_ends_at', '<=', $now)->count();

        $paymentProofs = PaymentProof::with('user')->latest()->limit(200)->get()->map(function ($p) {
            return [
                'id' => $p->id,
                'user_id' => $p->user_id,
                'client_name' => $p->user?->name ?? 'Klien Dihapus',
                'client_email' => $p->user?->email,
                'plan_name' => $p->plan_name,
                'amount' => $p->amount,
                'proof_url' => $p->proof_url,
                'original_filename' => $p->original_filename,
                'bank_source' => $p->bank_source,
                'notes' => $p->notes,
                'status' => $p->status,
                'admin_notes' => $p->admin_notes,
                'uploaded_by_role' => $p->uploaded_by_role,
                'created_at' => $p->created_at->format('d M Y H:i'),
                'verified_at' => $p->verified_at?->format('d M Y H:i'),
            ];
        });

        return Inertia::render('Admin/Clients/Index', [
            'clients' => $clientItems,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'paymentProofs' => $paymentProofs,
            'telegramContact' => (string) SiteSetting::get('telegram_contact', 'FauziRahman95'),
            'trialLimit' => $trialLimit,
            'metrics' => [
                'total_clients' => $totalClients,
                'active_subscribers' => $activeSubscribersCount,
                'trial_clients' => $trialCount,
                'expired_clients' => $expiredCount,
                'pending_proofs_count' => $paymentProofs->where('status', 'pending')->count(),
                'estimated_mrr' => $activeSubscribersCount * (int) SiteSetting::get('pricing_monthly_price', 450000),
                'total_gateway_requests_today' => $totalGatewayRequestsToday,
            ],
        ]);
    }

    public function extendSubscription(Request $request, User $user): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $days = (int) ($validated['days'] ?? 30);

        $updatedUser = DB::transaction(function () use ($user, $days) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $base = ($locked->subscription_ends_at && $locked->subscription_ends_at->isFuture())
                ? $locked->subscription_ends_at
                : now();
            $locked->subscription_ends_at = $base->copy()->addDays($days);
            $locked->save();

            return $locked;
        });

        AuditTrailService::record('client.subscription_extended', 'billing_saas', User::class, $updatedUser->id, null, [
            'days' => $days,
            'subscription_ends_at' => $updatedUser->subscription_ends_at?->toIso8601String(),
        ], null, $request);

        return back()->with('success', "Masa langganan {$updatedUser->name} berhasil diperpanjang {$days} hari (s/d {$updatedUser->subscription_ends_at->format('d M Y')}).");
    }

    public function setTrial(Request $request, User $user): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        $oldEnd = $user->subscription_ends_at?->toIso8601String();
        $user->subscription_ends_at = null;
        $user->save();

        AuditTrailService::record('client.set_trial', 'billing_saas', User::class, $user->id, [
            'subscription_ends_at' => $oldEnd,
        ], ['subscription_ends_at' => null], null, $request);

        $trialLimit = (int) SiteSetting::get('pricing_trial_limit', 50);

        return back()->with('success', "Status {$user->name} berhasil dikembalikan ke status Trial ({$trialLimit} request/hari).");
    }

    public function revokeTokens(Request $request, User $user): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        $count = $user->tokens()->count();
        $user->tokens()->delete();

        AuditTrailService::record('client.tokens_revoked', 'security', User::class, $user->id, ['tokens_count' => $count], ['tokens_count' => 0], null, $request);

        return back()->with('success', "Seluruh API Key {$user->name} berhasil dicabut.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        abort_if($user->id === $request->user()->id, 400, 'Tidak dapat menghapus akun Anda sendiri.');
        abort_if($user->hasRole('superadmin'), 403, 'Tidak dapat menghapus akun Superadmin lain.');

        $name = $user->name;
        $userId = $user->id;

        foreach ($user->paymentProofs as $proof) {
            if ($proof->proof_image) {
                Storage::disk(PaymentProof::DISK)->delete($proof->proof_image);
            }
        }

        $user->tokens()->delete();
        $user->delete();

        AuditTrailService::record('client.deleted', 'security', User::class, $userId, ['name' => $name], null, null, $request);

        return back()->with('success', "Akun klien {$name} berhasil dihapus.");
    }
}
