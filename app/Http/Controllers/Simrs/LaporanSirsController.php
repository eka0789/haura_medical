<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\IntegrationSyncLog;
use App\Services\Simrs\SirsReportingService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LaporanSirsController extends Controller
{
    public function index(Request $request, SirsReportingService $sirs): Response
    {
        $from = $request->query('from');
        $to = $request->query('to');

        return Inertia::render('Simrs/LaporanSirs', [
            'report' => $sirs->generateReport($from, $to),
            'aplicaresLogs' => IntegrationSyncLog::query()
                ->where('target', 'BPJS_APLICARES')
                ->latest('id')
                ->limit(10)
                ->get(),
        ]);
    }
}
