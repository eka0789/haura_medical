<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\IntegrationSyncLog;
use App\Models\Simrs\Bed;
use App\Models\Simrs\Invoice;
use App\Models\Simrs\Patient;
use App\Models\Simrs\Prescription;
use App\Models\Simrs\Visit;
use App\Services\Simrs\AccountingService;
use App\Services\Simrs\PharmacyService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SimrsDashboardController extends Controller
{
    public function index(Request $request, PharmacyService $pharmacy, AccountingService $accounting): Response
    {
        $today = now()->toDateString();
        $alerts = $pharmacy->alerts();
        $canViewRevenue = $request->user()?->can('simrs.akuntansi.view') ?? false;
        $finance = $canViewRevenue
            ? $accounting->reports(now()->startOfMonth()->toDateString(), $today)
            : null;

        return Inertia::render('Simrs/Dashboard', [
            'stats' => [
                'patients_total' => Patient::count(),
                'visits_today' => Visit::whereDate('registered_at', $today)->count(),
                'igd_active' => Visit::where('visit_type', 'IGD')->whereNotIn('status', ['COMPLETED', 'CANCELLED'])->count(),
                'beds_available' => Bed::where('status', 'AVAILABLE')->where('is_active', true)->count(),
                'beds_total' => Bed::where('is_active', true)->count(),
                'prescriptions_pending' => Prescription::where('status', 'ORDERED')->count(),
                'unpaid_invoices' => Invoice::whereIn('status', ['OPEN', 'PARTIAL'])->count(),
                'revenue_month' => $finance ? $finance['income_statement']['total_revenue'] : null,
                'sync_failed' => IntegrationSyncLog::where('status', 'failed')->count(),
            ],
            'recentVisits' => Visit::with(['patient:id,medical_record_no,name', 'poliklinik:id,name', 'doctor:id,name'])
                ->latest('registered_at')
                ->limit(10)
                ->get(),
            'pharmacyAlerts' => [
                'low_stock_count' => $alerts['low_stock']->count(),
                'near_expiry_count' => $alerts['near_expiry']->count(),
            ],
        ]);
    }
}
