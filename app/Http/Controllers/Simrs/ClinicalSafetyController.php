<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\DiagnosticOrder;
use App\Models\Simrs\Patient;
use App\Models\Simrs\Prescription;
use App\Models\Simrs\SbarHandover;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use App\Services\Simrs\ClinicalSafetyService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClinicalSafetyController extends Controller
{
    public function index(Request $request): Response
    {
        $slaTarget = (int) config('simrs.safety.critical_value_sla_minutes', 30);

        $handovers = SbarHandover::query()
            ->with(['visit:id,visit_no', 'patient:id,medical_record_no,name', 'sender:id,name', 'receiver:id,name', 'tbakConfirmedBy:id,name'])
            ->latest('id')
            ->limit(40)
            ->get();

        $criticalOrders = DiagnosticOrder::query()
            ->with(['visit:id,visit_no', 'patient:id,medical_record_no,name', 'verifiedBy:id,name', 'criticalAcknowledgedBy:id,name'])
            ->where('is_critical', true)
            ->latest('id')
            ->limit(30)
            ->get();

        $activeVisits = Visit::query()
            ->with(['patient:id,medical_record_no,name', 'poliklinik:id,name'])
            ->whereIn('status', ['REGISTERED', 'IN_PROGRESS', 'ADMITTED'])
            ->latest('id')
            ->limit(30)
            ->get();

        $recentPatients = Patient::query()
            ->select(['id', 'medical_record_no', 'name', 'birth_date'])
            ->latest('id')
            ->limit(25)
            ->get();

        $recentPrescriptions = Prescription::query()
            ->with(['patient:id,medical_record_no,name'])
            ->latest('id')
            ->limit(20)
            ->get();

        $clinicians = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['dokter', 'perawat', 'penunjang', 'admin_rs']))
            ->select(['id', 'name'])
            ->orderBy('name')
            ->get();

        return Inertia::render('Simrs/ClinicalSafety', [
            'slaTargetMinutes' => $slaTarget,
            'handovers' => $handovers,
            'criticalOrders' => $criticalOrders,
            'activeVisits' => $activeVisits,
            'recentPatients' => $recentPatients,
            'recentPrescriptions' => $recentPrescriptions,
            'clinicians' => $clinicians,
            'summary' => [
                'pending_tbak' => $handovers->where('status', 'PENDING_TBAK')->count(),
                'unacknowledged_critical' => $criticalOrders->whereNull('critical_acknowledged_at')->count(),
                'within_sla_critical' => $criticalOrders->whereNotNull('critical_sla_minutes')->where('critical_sla_minutes', '<=', $slaTarget)->count(),
            ],
        ]);
    }

    public function storeSbar(Request $request, ClinicalSafetyService $service): RedirectResponse
    {
        $validated = $request->validate([
            'visit_id' => ['required', 'exists:visits,id'],
            'receiver_id' => ['nullable', 'exists:users,id'],
            'handover_type' => ['required', 'in:SHIFT_HANDOVER,CRITICAL_VALUE,CONSULT_DPJP,TRANSFER_UNIT'],
            'situation' => ['required', 'string', 'max:2000'],
            'background' => ['required', 'string', 'max:2000'],
            'assessment' => ['required', 'string', 'max:2000'],
            'recommendation' => ['required', 'string', 'max:2000'],
            'tbak_required' => ['nullable', 'boolean'],
        ]);

        $visit = Visit::query()->findOrFail($validated['visit_id']);
        $service->createSbarHandover($visit, $validated, $request->user());

        return back()->with('success', 'Handover SBAR berhasil dicatat.');
    }

    public function confirmTbak(Request $request, SbarHandover $handover, ClinicalSafetyService $service): RedirectResponse
    {
        $validated = $request->validate([
            'tbak_readback_notes' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        try {
            $service->confirmTbak($handover, $validated['tbak_readback_notes'], $request->user());

            return back()->with('success', 'Konfirmasi TBaK (Tulis-Baca-Konfirmasi) telah tercatat.');
        } catch (DomainException $e) {
            if ((int) $e->getCode() === 403) {
                abort(403, $e->getMessage());
            }

            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function acknowledgeCritical(Request $request, DiagnosticOrder $order, ClinicalSafetyService $service): RedirectResponse
    {
        $validated = $request->validate([
            'notified_to' => ['nullable', 'string', 'max:150'],
            'create_sbar' => ['nullable', 'boolean'],
            'assessment' => ['nullable', 'string', 'max:1000'],
            'recommendation' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $acknowledged = $service->acknowledgeCriticalOrder($order, $validated, $request->user());

            return back()->with('success', "Nilai kritis {$acknowledged->order_no} ditindaklanjuti dalam {$acknowledged->critical_sla_minutes} menit.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function exportSipnapCsv(Request $request, ClinicalSafetyService $service): StreamedResponse
    {
        $rows = $service->buildSipnapRows();
        AuditTrailService::recordPhiAccess('phi.export', 'farmasi', null, null, 'Ekspor laporan SIPNAP Narkotika & Psikotropika', $request);

        $filename = 'laporan-sipnap-'.now()->format('Y-m').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
