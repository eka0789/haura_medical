<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\Invoice;
use App\Services\Simrs\BillingService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KasirController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Simrs/Kasir', [
            'invoices' => Invoice::with(['patient:id,medical_record_no,name', 'visit:id,visit_no,visit_type,status', 'insurer:id,code,name', 'items', 'payments'])
                ->latest('id')
                ->limit(40)
                ->get(),
        ]);
    }

    public function addItem(Request $request, Invoice $invoice, BillingService $billing): RedirectResponse
    {
        $validated = $request->validate([
            'item_type' => ['required', 'in:ADMIN,DOCTOR,ACTION,MEDICINE,ROOM,LAB,RADIOLOGY'],
            'description' => ['required', 'string', 'max:180'],
            'qty' => ['required', 'integer', 'min:1', 'max:500'],
            'unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        try {
            $billing->addItem($invoice, $validated, $request->user());

            return back()->with('success', "Item ditambahkan ke tagihan {$invoice->invoice_no}.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function applyDiscount(Request $request, Invoice $invoice, BillingService $billing): RedirectResponse
    {
        $validated = $request->validate([
            'discount_amount' => ['required', 'numeric', 'min:0'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $billing->applyDiscountAndDeposit(
                $invoice,
                (float) $validated['discount_amount'],
                (float) ($validated['deposit_amount'] ?? 0),
                $request->user()
            );

            return back()->with('success', "Diskon / deposit untuk {$invoice->invoice_no} berhasil diterapkan.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function pay(Request $request, Invoice $invoice, BillingService $billing): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'in:CASH,TRANSFER,QRIS,BPJS,DEPOSIT'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $res = $billing->pay($invoice, $validated, $request->user());
            $msg = $res['idempotent_replay']
                ? "Transaksi {$res['payment']->payment_no} sudah diproses sebelumnya (idempotent)."
                : "Pembayaran {$res['payment']->payment_no} berhasil dicatat.";

            return back()->with('success', $msg);
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function voidInvoice(Request $request, Invoice $invoice, BillingService $billing): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $billing->voidInvoice($invoice, $validated['reason'], $request->user());

            return back()->with('success', "Tagihan {$invoice->invoice_no} berhasil di-VOID.");
        } catch (DomainException|AuthorizationException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function refund(Request $request, Invoice $invoice, BillingService $billing): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:255'],
            'method' => ['nullable', 'in:CASH,TRANSFER,QRIS,BPJS'],
        ]);

        try {
            $billing->refundPayment(
                $invoice,
                (float) $validated['amount'],
                $validated['reason'],
                $request->user(),
                $validated['method'] ?? null
            );

            return back()->with('success', "Refund untuk {$invoice->invoice_no} berhasil diproses.");
        } catch (DomainException|AuthorizationException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
