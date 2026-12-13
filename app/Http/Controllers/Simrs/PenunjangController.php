<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\DiagnosticOrder;
use App\Models\Simrs\Tariff;
use App\Models\Simrs\Visit;
use App\Services\Interop\Hl7LisService;
use App\Services\Simrs\DiagnosticService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PenunjangController extends Controller
{
    public function index(Request $request): Response
    {
        $type = strtoupper((string) $request->query('type', 'ALL'));
        $criticalOnly = $request->boolean('critical');

        $orders = DiagnosticOrder::with([
            'visit:id,visit_no,visit_type',
            'patient:id,medical_record_no,name,birth_date,gender',
            'orderedBy:id,name',
            'verifiedBy:id,name',
            'tariff:id,code,name,price',
        ])
            ->when(in_array($type, ['LAB', 'RADIOLOGY'], true), fn ($q) => $q->where('order_type', $type))
            ->when($criticalOnly, fn ($q) => $q->where('is_critical', true))
            ->latest('id')
            ->limit(60)
            ->get();

        return Inertia::render('Simrs/Penunjang', [
            'filters' => [
                'type' => $type,
                'critical' => $criticalOnly,
            ],
            'orders' => $orders,
            'activeVisits' => Visit::with('patient:id,medical_record_no,name')
                ->whereNotIn('status', ['COMPLETED', 'CANCELLED'])
                ->latest('registered_at')
                ->limit(40)
                ->get(['id', 'visit_no', 'patient_id', 'visit_type']),
            'tariffs' => Tariff::query()
                ->whereIn('category', ['LAB', 'RADIOLOGY'])
                ->where('is_active', true)
                ->orderBy('category')
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'category', 'price']),
            'stats' => [
                'pending_count' => DiagnosticOrder::whereIn('status', ['ORDERED', 'IN_PROGRESS'])->count(),
                'completed_unverified' => DiagnosticOrder::whereIn('status', ['COMPLETED', 'RESULT_ENTERED'])->count(),
                'critical_count' => DiagnosticOrder::where('is_critical', true)->where('status', '!=', 'CANCELLED')->count(),
                'verified_today' => DiagnosticOrder::where('status', 'VERIFIED')->whereDate('verified_at', now()->toDateString())->count(),
            ],
        ]);
    }

    public function storeOrder(Request $request, DiagnosticService $service): RedirectResponse
    {
        $validated = $request->validate([
            'visit_id' => ['required', 'exists:visits,id'],
            'order_type' => ['required', 'in:LAB,RADIOLOGY'],
            'priority' => ['nullable', 'in:ROUTINE,URGENT,STAT'],
            'tariff_id' => ['nullable', 'exists:tariffs,id'],
            'test_name' => ['nullable', 'string', 'max:180'],
            'clinical_notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $visit = Visit::findOrFail($validated['visit_id']);
            $order = $service->createOrder($visit, $validated, $request->user());

            return back()->with('success', "Permintaan penunjang {$order->order_no} ({$order->test_name}) berhasil dibuat & ditagihkan.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function submitResult(Request $request, DiagnosticOrder $order, DiagnosticService $service): RedirectResponse
    {
        $validated = $request->validate([
            'result_summary' => ['required', 'string'],
            'is_critical' => ['nullable', 'boolean'],
            'result_items' => ['nullable', 'array'],
            'result_items.*.parameter' => ['required_with:result_items', 'string', 'max:120'],
            'result_items.*.value' => ['required_with:result_items', 'string', 'max:120'],
            'result_items.*.unit' => ['nullable', 'string', 'max:40'],
            'result_items.*.reference_range' => ['nullable', 'string', 'max:80'],
            'result_items.*.flag' => ['nullable', 'in:NORMAL,HIGH,LOW,CRITICAL'],
        ]);

        try {
            $updated = $service->submitResult($order, $validated, $request->user());
            $prefix = $updated->is_critical ? '[NILAI KRITIS] ' : '';

            return back()->with('success', "{$prefix}Hasil pemeriksaan {$updated->order_no} berhasil disimpan.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function verifyResult(Request $request, DiagnosticOrder $order, DiagnosticService $service): RedirectResponse
    {
        try {
            $verified = $service->verifyResult($order, $request->user());

            return back()->with('success', "Hasil {$verified->order_no} telah diverifikasi & dikunci.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function cancelOrder(Request $request, DiagnosticOrder $order, DiagnosticService $service): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $service->cancelOrder($order, $validated['reason'], $request->user());

            return back()->with('success', "Order {$order->order_no} dibatalkan.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function previewHl7Orm(DiagnosticOrder $order, Hl7LisService $hl7): JsonResponse
    {
        return response()->json([
            'order_no' => $order->order_no,
            'message_type' => 'ORM^O01',
            'hl7_payload' => $hl7->generateOrmO01($order),
        ]);
    }
}
