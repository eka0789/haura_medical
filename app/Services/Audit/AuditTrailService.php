<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Security\PiiRedactor;
use Illuminate\Http\Request;

class AuditTrailService
{
    public static function record(
        string $action,
        string $module,
        ?string $auditableType = null,
        string|int|null $auditableId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
        ?Request $request = null,
        ?User $actor = null,
    ): void {
        try {
            $req = $request ?? (app()->runningInConsole() ? null : request());
            $user = $actor ?? $req?->user() ?? auth()->user();

            $role = null;
            if ($user && method_exists($user, 'getRoleNames')) {
                $role = $user->getRoleNames()->implode(',');
            }

            $actorName = $user?->name ?? (app()->runningInConsole() ? 'console' : 'system');
            $auditableIdStr = $auditableId !== null ? (string) $auditableId : null;
            $redactedOld = $oldValues !== null ? PiiRedactor::redact($oldValues) : null;
            $redactedNew = $newValues !== null ? PiiRedactor::redact($newValues) : null;
            $createdAt = now();

            $prevHash = AuditLog::query()
                ->whereNotNull('row_hash')
                ->latest('id')
                ->value('row_hash') ?? str_repeat('0', 64);

            $rowHash = self::computeRowHash($prevHash, [
                'user_id' => $user?->id,
                'actor_name' => $actorName,
                'actor_role' => $role ?: null,
                'action' => $action,
                'module' => $module,
                'auditable_type' => $auditableType,
                'auditable_id' => $auditableIdStr,
                'reason' => $reason,
                'created_at' => $createdAt->format('Y-m-d H:i:s'),
            ]);

            AuditLog::create([
                'user_id' => $user?->id,
                'actor_name' => $actorName,
                'actor_role' => $role ?: null,
                'action' => $action,
                'module' => $module,
                'auditable_type' => $auditableType,
                'auditable_id' => $auditableIdStr,
                'old_values' => $redactedOld,
                'new_values' => $redactedNew,
                'reason' => $reason,
                'ip_address' => $req?->ip(),
                'user_agent' => $req ? substr((string) $req->userAgent(), 0, 500) : null,
                'prev_hash' => $prevHash,
                'row_hash' => $rowHash,
                'created_at' => $createdAt,
            ]);
        } catch (\Throwable) {
            // Never crash primary clinical/operational flow if audit log write hits transient error
        }
    }

    public static function recordPhiAccess(
        string $action,
        string $module,
        ?string $auditableType = null,
        string|int|null $auditableId = null,
        ?string $reason = null,
        ?Request $request = null,
        ?User $actor = null,
    ): void {
        self::record(
            action: $action,
            module: $module,
            auditableType: $auditableType,
            auditableId: $auditableId,
            oldValues: null,
            newValues: ['phi_access' => true],
            reason: $reason,
            request: $request,
            actor: $actor,
        );
    }

    /**
     * Verify tamper-evident HMAC-SHA256 hash chain across chained audit log records.
     *
     * @return array{verified: bool, checked_count: int, broken_at_id: int|null, message: string}
     */
    public static function verifyIntegrityChain(int $limit = 500): array
    {
        $rows = AuditLog::query()
            ->whereNotNull('row_hash')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        if ($rows->isEmpty()) {
            return [
                'verified' => true,
                'checked_count' => 0,
                'broken_at_id' => null,
                'message' => 'Belum ada log berantai yang tercatat.',
            ];
        }

        $expectedPrev = str_repeat('0', 64);

        foreach ($rows as $index => $row) {
            if ($index > 0 && $row->prev_hash !== $expectedPrev) {
                return [
                    'verified' => false,
                    'checked_count' => $index + 1,
                    'broken_at_id' => $row->id,
                    'message' => "Rantai prev_hash terputus pada AuditLog ID #{$row->id}.",
                ];
            }

            $recomputed = self::computeRowHash((string) $row->prev_hash, [
                'user_id' => $row->user_id,
                'actor_name' => $row->actor_name,
                'actor_role' => $row->actor_role,
                'action' => $row->action,
                'module' => $row->module,
                'auditable_type' => $row->auditable_type,
                'auditable_id' => $row->auditable_id,
                'reason' => $row->reason,
                'created_at' => $row->created_at?->format('Y-m-d H:i:s'),
            ]);

            if (! hash_equals($recomputed, (string) $row->row_hash)) {
                return [
                    'verified' => false,
                    'checked_count' => $index + 1,
                    'broken_at_id' => $row->id,
                    'message' => "Hash integritas tidak cocok pada AuditLog ID #{$row->id} (indikasi modifikasi langsung DB).",
                ];
            }

            $expectedPrev = (string) $row->row_hash;
        }

        return [
            'verified' => true,
            'checked_count' => $rows->count(),
            'broken_at_id' => null,
            'message' => "Seluruh {$rows->count()} catatan audit log terverifikasi utuh.",
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private static function computeRowHash(string $prevHash, array $fields): string
    {
        $canonical = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash_hmac('sha256', $prevHash.'|'.$canonical, (string) config('app.key'));
    }
}
