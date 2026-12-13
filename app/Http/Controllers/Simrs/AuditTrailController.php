<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\IntegrationSyncLog;
use App\Services\Audit\AuditTrailService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditTrailController extends Controller
{
    public function index(Request $request): Response
    {
        $action = trim((string) $request->query('action', ''));

        $logs = AuditLog::with('user:id,name,email')
            ->when($action !== '', fn ($q) => $q->where('action', 'like', "%{$action}%"))
            ->latest('id')
            ->limit(100)
            ->get();

        $syncLogs = IntegrationSyncLog::query()->latest('id')->limit(50)->get();

        return Inertia::render('Simrs/AuditTrail', [
            'filters' => ['action' => $action],
            'auditLogs' => $logs,
            'syncLogs' => $syncLogs,
            'integrityChain' => AuditTrailService::verifyIntegrityChain(500),
        ]);
    }
}
