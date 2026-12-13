<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\ChartOfAccount;
use App\Models\Simrs\FiscalPeriod;
use App\Models\Simrs\Journal;
use App\Services\Simrs\AccountingService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AkuntansiController extends Controller
{
    public function index(Request $request, AccountingService $accounting): Response
    {
        $from = $request->query('from', now()->startOfMonth()->toDateString());
        $to = $request->query('to', now()->toDateString());

        return Inertia::render('Simrs/Akuntansi', [
            'filters' => ['from' => $from, 'to' => $to],
            'accounts' => ChartOfAccount::where('is_active', true)->orderBy('code')->get(),
            'periods' => FiscalPeriod::orderByDesc('period_code')->limit(12)->get(),
            'journals' => Journal::with(['lines.account:id,code,name', 'fiscalPeriod:id,period_code', 'reversedBy:id,journal_no,reversal_of_id'])
                ->latest('id')
                ->limit(40)
                ->get(),
            'reports' => $accounting->reports($from, $to),
        ]);
    }

    public function postJournal(Request $request, AccountingService $accounting): RedirectResponse
    {
        $validated = $request->validate([
            'journal_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'exists:chart_of_accounts,id'],
            'lines.*.debit' => ['required', 'numeric', 'min:0'],
            'lines.*.credit' => ['required', 'numeric', 'min:0'],
        ]);

        try {
            $journal = $accounting->postJournal($validated, $validated['lines'], $request->user());

            return back()->with('success', "Jurnal {$journal->journal_no} berhasil diposting.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function reverseJournal(Request $request, Journal $journal, AccountingService $accounting): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $rev = $accounting->reverseJournal($journal, $validated['reason'], $request->user());

            return back()->with('success', "Jurnal pembalik {$rev->journal_no} berhasil dibuat.");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function closePeriod(Request $request, FiscalPeriod $period, AccountingService $accounting): RedirectResponse
    {
        try {
            $accounting->closePeriod($period, $request->user());

            return back()->with('success', "Periode {$period->period_code} berhasil ditutup (CLOSED).");
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
