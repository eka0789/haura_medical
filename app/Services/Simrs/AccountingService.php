<?php

namespace App\Services\Simrs;

use App\Models\Simrs\ChartOfAccount;
use App\Models\Simrs\FiscalPeriod;
use App\Models\Simrs\Journal;
use App\Models\Simrs\JournalLine;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AccountingService
{
    public function __construct(
        private readonly AuditTrailService $audit,
        private readonly DocumentNumberService $numbers,
    ) {}

    public function ensureOpenPeriod(string $date): FiscalPeriod
    {
        $carbon = Carbon::parse($date);
        $periodCode = $carbon->format('Y-m');

        $period = FiscalPeriod::query()->where('period_code', $periodCode)->first();
        if (! $period) {
            $period = FiscalPeriod::create([
                'period_code' => $periodCode,
                'start_date' => $carbon->copy()->startOfMonth()->toDateString(),
                'end_date' => $carbon->copy()->endOfMonth()->toDateString(),
                'status' => 'OPEN',
            ]);
        }

        if ($period->status === 'CLOSED') {
            throw new DomainException("Periode akuntansi {$periodCode} sudah ditutup (CLOSED) dan terkunci.", 422);
        }

        return $period;
    }

    public function postJournal(array $header, array $lines, ?User $actor = null): Journal
    {
        if (count($lines) < 2) {
            throw new DomainException('Jurnal double-entry minimal membutuhkan 2 baris akun.', 422);
        }

        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($lines as $line) {
            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);
            if ($debit < 0 || $credit < 0 || ($debit === 0.0 && $credit === 0.0)) {
                throw new DomainException('Nominal debit/kredit pada baris jurnal tidak valid.', 422);
            }
            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        $totalDebit = round($totalDebit, 2);
        $totalCredit = round($totalCredit, 2);

        if ($totalDebit <= 0 || abs($totalDebit - $totalCredit) > 0.001) {
            throw new DomainException("Jurnal tidak seimbang: total debit ({$totalDebit}) harus sama dengan total kredit ({$totalCredit}).", 422);
        }

        return DB::transaction(function () use ($header, $lines, $totalDebit, $totalCredit, $actor) {
            $journalDate = (string) ($header['journal_date'] ?? now()->toDateString());
            $period = $this->ensureOpenPeriod($journalDate);

            // Prevent duplicate automated posting for the exact same operational event when unique_key requested
            if (! empty($header['reference_type']) && ! empty($header['reference_id']) && empty($header['reversal_of_id']) && ! empty($header['prevent_duplicate'])) {
                $existing = Journal::query()
                    ->where('reference_type', $header['reference_type'])
                    ->where('reference_id', $header['reference_id'])
                    ->whereNull('reversal_of_id')
                    ->first();
                if ($existing) {
                    return $existing->load('lines.account');
                }
            }

            $prefix = 'JRN-'.Carbon::parse($journalDate)->format('Ym').'-';
            $journalNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $lastNo = Journal::query()
                    ->where('journal_no', 'like', $prefix.'%')
                    ->orderByDesc('id')
                    ->value('journal_no');

                return DocumentNumberService::extractTrailingNumber($lastNo, $prefix);
            });

            $journal = Journal::create([
                'journal_no' => $journalNo,
                'journal_date' => $journalDate,
                'fiscal_period_id' => $period->id,
                'reference_type' => $header['reference_type'] ?? null,
                'reference_id' => $header['reference_id'] ?? null,
                'description' => (string) ($header['description'] ?? 'Jurnal Umum'),
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'reversal_of_id' => $header['reversal_of_id'] ?? null,
                'created_by' => $actor?->id,
            ]);

            foreach ($lines as $line) {
                $account = isset($line['account_id'])
                    ? ChartOfAccount::query()->findOrFail($line['account_id'])
                    : ChartOfAccount::query()->where('code', $line['account_code'])->firstOrFail();

                JournalLine::create([
                    'journal_id' => $journal->id,
                    'account_id' => $account->id,
                    'description' => $line['description'] ?? $journal->description,
                    'debit' => round((float) ($line['debit'] ?? 0), 2),
                    'credit' => round((float) ($line['credit'] ?? 0), 2),
                ]);
            }

            $this->audit->record(
                action: 'accounting.journal.posted',
                module: 'accounting',
                auditableType: Journal::class,
                auditableId: $journal->id,
                newValues: [
                    'journal_no' => $journal->journal_no,
                    'total_debit' => $totalDebit,
                    'total_credit' => $totalCredit,
                ],
                actor: $actor
            );

            return $journal->load('lines.account');
        });
    }

    public function reverseJournal(Journal $journal, string $reason, ?User $actor = null): Journal
    {
        if (Journal::query()->where('reversal_of_id', $journal->id)->exists()) {
            throw new DomainException("Jurnal {$journal->journal_no} sudah pernah dibalik (reversed).", 422);
        }

        $journal->loadMissing('lines.account');
        $reversedLines = $journal->lines->map(fn (JournalLine $line) => [
            'account_id' => $line->account_id,
            'description' => "Reversal {$journal->journal_no}: {$reason}",
            'debit' => (float) $line->credit,
            'credit' => (float) $line->debit,
        ])->all();

        $reversal = $this->postJournal([
            'journal_date' => now()->toDateString(),
            'reference_type' => $journal->reference_type,
            'reference_id' => $journal->reference_id,
            'description' => "Reversal [{$journal->journal_no}]: {$reason}",
            'reversal_of_id' => $journal->id,
        ], $reversedLines, $actor);

        $this->audit->record(
            action: 'accounting.journal.reversed',
            module: 'accounting',
            auditableType: Journal::class,
            auditableId: $journal->id,
            newValues: ['reversal_journal_no' => $reversal->journal_no],
            reason: $reason,
            actor: $actor
        );

        return $reversal;
    }

    public function closePeriod(FiscalPeriod $period, User $actor): FiscalPeriod
    {
        return DB::transaction(function () use ($period, $actor) {
            $locked = FiscalPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'CLOSED') {
                throw new DomainException("Periode {$locked->period_code} sudah berstatus CLOSED.", 422);
            }

            $locked->update([
                'status' => 'CLOSED',
                'closed_by' => $actor->id,
                'closed_at' => now(),
            ]);

            $this->audit->record(
                action: 'accounting.period.closed',
                module: 'accounting',
                auditableType: FiscalPeriod::class,
                auditableId: $locked->id,
                newValues: ['period_code' => $locked->period_code, 'status' => 'CLOSED'],
                actor: $actor
            );

            return $locked->fresh();
        });
    }

    public function reports(?string $from = null, ?string $to = null): array
    {
        $accounts = ChartOfAccount::query()->orderBy('code')->get();
        $lineTotals = JournalLine::query()
            ->selectRaw('account_id, COALESCE(SUM(debit), 0) as sum_debit, COALESCE(SUM(credit), 0) as sum_credit')
            ->whereHas('journal', function ($q) use ($from, $to) {
                if ($from) {
                    $q->where('journal_date', '>=', $from);
                }
                if ($to) {
                    $q->where('journal_date', '<=', $to);
                }
            })
            ->groupBy('account_id')
            ->get()
            ->keyBy('account_id');

        $trialBalance = [];
        $revenues = 0.0;
        $expenses = 0.0;
        $assets = 0.0;
        $liabilities = 0.0;
        $equity = 0.0;
        $cashBank = 0.0;

        foreach ($accounts as $acc) {
            $row = $lineTotals->get($acc->id);
            $debit = round((float) ($row->sum_debit ?? 0), 2);
            $credit = round((float) ($row->sum_credit ?? 0), 2);
            $net = $acc->normal_balance === 'DEBIT'
                ? round($debit - $credit, 2)
                : round($credit - $debit, 2);

            $trialBalance[] = [
                'code' => $acc->code,
                'name' => $acc->name,
                'type' => $acc->type,
                'normal_balance' => $acc->normal_balance,
                'debit' => $debit,
                'credit' => $credit,
                'ending_balance' => $net,
            ];

            match ($acc->type) {
                'REVENUE' => $revenues += $net,
                'EXPENSE' => $expenses += $net,
                'ASSET' => $assets += $net,
                'LIABILITY' => $liabilities += $net,
                'EQUITY' => $equity += $net,
                default => null,
            };

            if (in_array($acc->code, ['1101', '1102'], true)) {
                $cashBank += $net;
            }
        }

        $netIncome = round($revenues - $expenses, 2);

        return [
            'trial_balance' => $trialBalance,
            'income_statement' => [
                'total_revenue' => round($revenues, 2),
                'total_expense' => round($expenses, 2),
                'net_income' => $netIncome,
            ],
            'balance_sheet' => [
                'total_assets' => round($assets, 2),
                'total_liabilities' => round($liabilities, 2),
                'total_equity_plus_income' => round($equity + $netIncome, 2),
                'balanced' => abs(round($assets, 2) - round($liabilities + $equity + $netIncome, 2)) < 0.02,
            ],
            'cash_flow_summary' => [
                'cash_and_bank_balance' => round($cashBank, 2),
            ],
        ];
    }
}
