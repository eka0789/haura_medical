<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\MedicineBatch;
use App\Models\Simrs\Prescription;
use App\Models\Simrs\PurchaseOrder;
use App\Models\Simrs\StockMovement;
use App\Models\Simrs\StockTransfer;
use App\Models\Simrs\Supplier;
use App\Services\Simrs\PharmacyService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FarmasiController extends Controller
{
    public function index(PharmacyService $pharmacy): Response
    {
        return Inertia::render('Simrs/Farmasi', [
            'prescriptions' => Prescription::with(['patient:id,medical_record_no,name,allergies', 'visit:id,visit_no,status', 'items.medicine:id,code,name,unit'])
                ->latest('id')
                ->limit(40)
                ->get(),
            'medicines' => Medicine::withSum('batches', 'stock_qty')->orderBy('name')->get(),
            'batches' => MedicineBatch::with(['medicine:id,code,name,unit', 'supplier:id,name'])
                ->orderBy('expired_date')
                ->get(),
            'movements' => StockMovement::with(['medicine:id,code,name', 'batch:id,batch_no', 'user:id,name'])
                ->latest('id')
                ->limit(40)
                ->get(),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'alerts' => $pharmacy->alerts(),
            'purchaseOrders' => PurchaseOrder::with(['supplier:id,name', 'items.medicine:id,name'])->latest('id')->limit(20)->get(),
            'transfers' => StockTransfer::with(['medicine:id,name', 'transferredBy:id,name'])->latest('id')->limit(20)->get(),
            'sipnapSummary' => $pharmacy->sipnapSummary(),
        ]);
    }

    public function receiveStock(Request $request, PharmacyService $pharmacy): RedirectResponse
    {
        $validated = $request->validate([
            'medicine_id' => ['required', 'exists:medicines,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'batch_no' => ['required', 'string', 'max:60'],
            'expired_date' => ['required', 'date', 'after:today'],
            'qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'warehouse' => ['nullable', 'in:GUDANG_UTAMA,DEPO_FARMASI,DEPO_IGD,DEPO_OK,DEPO_RANAP'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $batch = $pharmacy->receiveStock($validated, $request->user());

            return back()->with('success', "Stok batch {$batch->batch_no} diterima (saldo: {$batch->stock_qty}).");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function dispense(Request $request, Prescription $prescription, PharmacyService $pharmacy): RedirectResponse
    {
        try {
            $rx = $pharmacy->dispense($prescription, $request->user());

            return back()->with('success', "Resep {$rx->prescription_no} berhasil didispensing (FEFO).");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function opname(Request $request, MedicineBatch $batch, PharmacyService $pharmacy): RedirectResponse
    {
        $validated = $request->validate([
            'actual_qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'notes' => ['required', 'string', 'max:255'],
        ]);

        try {
            $pharmacy->stockOpname($batch->id, (int) $validated['actual_qty'], $validated['notes'], $request->user());

            return back()->with('success', "Stok opname batch {$batch->batch_no} tercatat.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function returnPrescription(Request $request, Prescription $prescription, PharmacyService $pharmacy): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $pharmacy->returnDispensed($prescription, $validated['reason'], $request->user());

            return back()->with('success', "Retur obat untuk resep {$prescription->prescription_no} berhasil.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function transferStock(Request $request, PharmacyService $pharmacy): RedirectResponse
    {
        $validated = $request->validate([
            'medicine_id' => ['required', 'exists:medicines,id'],
            'from_warehouse' => ['required', 'in:GUDANG_UTAMA,DEPO_FARMASI,DEPO_IGD,DEPO_OK,DEPO_RANAP'],
            'to_warehouse' => ['required', 'in:GUDANG_UTAMA,DEPO_FARMASI,DEPO_IGD,DEPO_OK,DEPO_RANAP'],
            'qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'notes' => ['required', 'string', 'max:255'],
        ]);

        try {
            $trf = $pharmacy->transferStock(
                (int) $validated['medicine_id'],
                $validated['from_warehouse'],
                $validated['to_warehouse'],
                (int) $validated['qty'],
                $validated['notes'],
                $request->user()
            );

            return back()->with('success', "Mutasi stok {$trf->transfer_no} ({$trf->from_warehouse} → {$trf->to_warehouse}) berhasil.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function storePurchaseOrder(Request $request, PharmacyService $pharmacy): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'warehouse' => ['nullable', 'in:GUDANG_UTAMA,DEPO_FARMASI,DEPO_IGD,DEPO_OK,DEPO_RANAP'],
            'notes' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => ['required', 'exists:medicines,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $po = $pharmacy->createPurchaseOrder($validated, $request->user());

            return back()->with('success', "Purchase Order {$po->po_no} berhasil dibuat.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function receivePurchaseOrder(Request $request, PurchaseOrder $po, PharmacyService $pharmacy): RedirectResponse
    {
        try {
            $received = $pharmacy->receivePurchaseOrder($po, $request->user());

            return back()->with('success', "PO {$received->po_no} diterima ke gudang & dijurnal akuntansi.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
