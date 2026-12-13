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

            AuditLog::create([
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? (app()->runningInConsole() ? 'console' : 'system'),
                'actor_role' => $role ?: null,
                'action' => $action,
                'module' => $module,
                'auditable_type' => $auditableType,
                'auditable_id' => $auditableId !== null ? (string) $auditableId : null,
                'old_values' => $oldValues !== null ? PiiRedactor::redact($oldValues) : null,
                'new_values' => $newValues !== null ? PiiRedactor::redact($newValues) : null,
                'reason' => $reason,
                'ip_address' => $req?->ip(),
                'user_agent' => $req ? substr((string) $req->userAgent(), 0, 500) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Never crash primary clinical/operational flow if audit log write hits transient error
        }
    }
}
