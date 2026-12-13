<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\MedicineBatch;
use App\Models\Simrs\Prescription;
use App\Models\Simrs\StockMovement;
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
            'warehouse' => ['nullable', 'in:GUDANG_UTAMA,DEPO_FARMASI,DEPO_IGD'],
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
}
