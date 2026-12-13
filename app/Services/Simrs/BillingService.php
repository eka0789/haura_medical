<?php

namespace App\Services\Simrs;

use App\Models\Simrs\Invoice;
use App\Models\Simrs\InvoiceItem;
use App\Models\Simrs\Payment;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BillingService
{
    public function __construct(
        private readonly AccountingService $accounting,
        private readonly AuditTrailService $audit,
        private readonly DocumentNumberService $numbers,
    ) {}

    public function ensureInvoiceForVisit(Visit $visit): Invoice
    {
        return DB::transaction(function () use ($visit) {
            $existing = Invoice::query()->where('visit_id', $visit->id)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            $prefix = 'INV-'.now()->format('Ymd').'-';
            $invoiceNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $lastNo = Invoice::query()
                    ->where('invoice_no', 'like', $prefix.'%')
                    ->orderByDesc('id')
                    ->value('invoice_no');

                return DocumentNumberService::extractTrailingNumber($lastNo, $prefix);
            });

            return Invoice::create([
                'invoice_no' => $invoiceNo,
                'visit_id' => $visit->id,
                'patient_id' => $visit->patient_id,
                'insurer_id' => $visit->insurer_id,
                'subtotal' => 0,
                'discount_amount' => 0,
                'deposit_amount' => 0,
                'total_amount' => 0,
                'paid_amount' => 0,
                'status' => 'OPEN',
            ]);
        });
    }

    public function addItem(Invoice $invoice, array $item, ?User $actor = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $item, $actor) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['PAID', 'VOID', 'REFUNDED'], true)) {
                throw new DomainException("Tagihan {$locked->invoice_no} sudah berstatus {$locked->status} dan terkunci.", 422);
            }

            $qty = max(1, (int) ($item['qty'] ?? 1));
            $unitPrice = round((float) $item['unit_price'], 2);
            $subtotal = round($qty * $unitPrice, 2);
            $refKey = $item['reference_key'] ?? null;

            if ($refKey !== null && $refKey !== '') {
                $existingItem = InvoiceItem::query()
                    ->where('invoice_id', $locked->id)
                    ->where('reference_key', $refKey)
                    ->first();

                if ($existingItem) {
                    $existingItem->update([
                        'description' => (string) $item['description'],
                        'qty' => $qty,
                        'unit_price' => $unitPrice,
                        'subtotal' => $subtotal,
                    ]);
                } else {
                    InvoiceItem::create([
                        'invoice_id' => $locked->id,
                        'item_type' => (string) ($item['item_type'] ?? 'ACTION'),
                        'reference_key' => $refKey,
                        'description' => (string) $item['description'],
                        'qty' => $qty,
                        'unit_price' => $unitPrice,
                        'subtotal' => $subtotal,
                    ]);
                }
            } else {
                InvoiceItem::create([
                    'invoice_id' => $locked->id,
                    'item_type' => (string) ($item['item_type'] ?? 'ACTION'),
                    'reference_key' => 'ITEM-'.Str::ulid()->toBase32(),
                    'description' => (string) $item['description'],
                    'qty' => $qty,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                ]);
            }

            return $this->recalculate($locked, $actor);
        });
    }

    public function applyDiscountAndDeposit(Invoice $invoice, float $discount, float $deposit, ?User $actor = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $discount, $deposit, $actor) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['PAID', 'VOID', 'REFUNDED'], true)) {
                throw new DomainException("Tagihan {$locked->invoice_no} terkunci ({$locked->status}).", 422);
            }

            $discount = round(max(0, $discount), 2);
            $deposit = round(max(0, $deposit), 2);

            if ($discount > (float) $locked->subtotal) {
                throw new DomainException('Diskon tidak boleh melebihi subtotal tagihan.', 422);
            }

            $locked->discount_amount = $discount;

            if ($deposit > 0) {
                $locked->deposit_amount = round((float) $locked->deposit_amount + $deposit, 2);

                Payment::create([
                    'payment_no' => 'DEP-'.now()->format('YmdHis').'-'.random_int(100, 999),
                    'invoice_id' => $locked->id,
                    'method' => 'DEPOSIT',
                    'type' => 'DEPOSIT',
                    'amount' => $deposit,
                    'received_by' => $actor?->id,
                    'paid_at' => now(),
                    'notes' => 'Deposit uang muka pasien',
                ]);

                $this->accounting->postJournal([
                    'journal_date' => now()->toDateString(),
                    'reference_type' => Invoice::class,
                    'reference_id' => $locked->id,
                    'description' => "Penerimaan Deposit {$locked->invoice_no}",
                ], [
                    ['account_code' => '1101', 'debit' => $deposit, 'credit' => 0],
                    ['account_code' => '2101', 'debit' => 0, 'credit' => $deposit],
                ], $actor);
            }

            $locked->save();

            return $this->recalculate($locked, $actor);
        });
    }

    public function pay(Invoice $invoice, array $data, ?User $actor = null): array
    {
        return DB::transaction(function () use ($invoice, $data, $actor) {
            $idempotencyKey = ! empty($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : null;

            if ($idempotencyKey !== null) {
                $existingPayment = Payment::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existingPayment) {
                    return [
                        'idempotent_replay' => true,
                        'payment' => $existingPayment,
                        'invoice' => $invoice->fresh('items', 'payments'),
                    ];
                }
            }

            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['PAID', 'VOID', 'REFUNDED'], true)) {
                throw new DomainException("Pembayaran ditolak: tagihan sudah berstatus {$locked->status}.", 422);
            }

            $remaining = round(max(0, (float) $locked->total_amount - (float) $locked->paid_amount - (float) $locked->deposit_amount), 2);
            $amount = round((float) $data['amount'], 2);

            if ($amount <= 0) {
                throw new DomainException('Nominal pembayaran harus lebih besar dari 0.', 422);
            }

            if ($amount > $remaining + 0.01) {
                throw new DomainException("Nominal pembayaran ({$amount}) melebihi sisa tagihan ({$remaining}).", 422);
            }

            $method = strtoupper((string) ($data['method'] ?? 'CASH'));
            $payment = Payment::create([
                'payment_no' => 'PAY-'.now()->format('YmdHis').'-'.random_int(100, 999),
                'idempotency_key' => $idempotencyKey,
                'invoice_id' => $locked->id,
                'method' => $method,
                'type' => 'PAYMENT',
                'amount' => $amount,
                'received_by' => $actor?->id,
                'paid_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            $locked->paid_amount = round((float) $locked->paid_amount + $amount, 2);
            $covered = round((float) $locked->paid_amount + (float) $locked->deposit_amount, 2);

            if ($covered >= (float) $locked->total_amount - 0.01) {
                $locked->status = 'PAID';
                $locked->settled_at = now();
            } else {
                $locked->status = 'PARTIAL';
            }
            $locked->save();

            // Auto double-entry accounting journal
            $debitAccount = match ($method) {
                'TRANSFER', 'QRIS' => '1102',
                'BPJS' => '1103',
                default => '1101',
            };

            $this->accounting->postJournal([
                'journal_date' => now()->toDateString(),
                'reference_type' => Payment::class,
                'reference_id' => $payment->id,
                'description' => "Pembayaran {$locked->invoice_no} ({$method})",
                'prevent_duplicate' => true,
            ], [
                ['account_code' => $debitAccount, 'debit' => $amount, 'credit' => 0],
                ['account_code' => '4101', 'debit' => 0, 'credit' => $amount],
            ], $actor);

            $this->recognizeDepositRevenueIfSettled($locked, $actor);

            // Settle outpatient visit status cleanly once paid
            if ($locked->status === 'PAID' && $locked->visit && $locked->visit->visit_type === 'RAJAL' && $locked->visit->status !== 'COMPLETED') {
                $locked->visit->update([
                    'status' => 'COMPLETED',
                    'completed_at' => now(),
                ]);
            }

            $this->audit->record(
                action: 'billing.payment.received',
                module: 'billing',
                auditableType: Invoice::class,
                auditableId: $locked->id,
                newValues: [
                    'payment_no' => $payment->payment_no,
                    'method' => $method,
                    'amount' => $amount,
                    'invoice_status' => $locked->status,
                ],
                actor: $actor
            );

            return [
                'idempotent_replay' => false,
                'payment' => $payment,
                'invoice' => $locked->fresh('items', 'payments'),
            ];
        });
    }

    public function voidInvoice(Invoice $invoice, string $reason, User $actor): Invoice
    {
        if (! $actor->hasAnyRole(['superadmin', 'admin_rs', 'kasir', 'akuntansi'])) {
            throw new AuthorizationException('Anda tidak berwenang melakukan void tagihan.');
        }

        return DB::transaction(function () use ($invoice, $reason, $actor) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'VOID') {
                throw new DomainException('Tagihan sudah berstatus VOID.', 422);
            }
            if ((float) $locked->paid_amount > 0) {
                throw new DomainException('Tagihan yang sudah memiliki pembayaran harus diproses via Refund sebelum Void.', 422);
            }

            $locked->update([
                'status' => 'VOID',
                'voided_by' => $actor->id,
                'void_reason' => $reason,
            ]);

            $this->audit->record(
                action: 'billing.invoice.voided',
                module: 'billing',
                auditableType: Invoice::class,
                auditableId: $locked->id,
                newValues: ['status' => 'VOID'],
                reason: $reason,
                actor: $actor
            );

            return $locked->fresh();
        });
    }

    public function refundPayment(Invoice $invoice, float $amount, string $reason, User $actor, ?string $method = null): Invoice
    {
        if (! $actor->hasAnyRole(['superadmin', 'admin_rs', 'kasir', 'akuntansi'])) {
            throw new AuthorizationException('Anda tidak berwenang melakukan refund pembayaran.');
        }

        return DB::transaction(function () use ($invoice, $amount, $reason, $actor, $method) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $amount = round($amount, 2);

            if ($amount <= 0 || $amount > (float) $locked->paid_amount) {
                throw new DomainException('Nominal refund tidak valid atau melebihi total pembayaran.', 422);
            }

            $resolvedMethod = $method ? strtoupper(trim($method)) : (
                Payment::query()
                    ->where('invoice_id', $locked->id)
                    ->where('type', 'PAYMENT')
                    ->latest('id')
                    ->value('method') ?? 'CASH'
            );

            $creditAccount = match ($resolvedMethod) {
                'TRANSFER', 'QRIS' => '1102',
                'BPJS' => '1103',
                default => '1101',
            };

            $refund = Payment::create([
                'payment_no' => 'RFD-'.now()->format('YmdHis').'-'.random_int(100, 999),
                'invoice_id' => $locked->id,
                'method' => $resolvedMethod,
                'type' => 'REFUND',
                'amount' => $amount,
                'received_by' => $actor->id,
                'paid_at' => now(),
                'notes' => $reason,
            ]);

            $locked->paid_amount = round((float) $locked->paid_amount - $amount, 2);
            $locked->status = ($locked->paid_amount <= 0 && (float) $locked->deposit_amount <= 0) ? 'REFUNDED' : 'PARTIAL';
            $locked->save();

            $this->accounting->postJournal([
                'journal_date' => now()->toDateString(),
                'reference_type' => Payment::class,
                'reference_id' => $refund->id,
                'description' => "Refund {$locked->invoice_no} ({$resolvedMethod}): {$reason}",
            ], [
                ['account_code' => '4101', 'debit' => $amount, 'credit' => 0],
                ['account_code' => $creditAccount, 'debit' => 0, 'credit' => $amount],
            ], $actor);

            $this->audit->record(
                action: 'billing.payment.refunded',
                module: 'billing',
                auditableType: Invoice::class,
                auditableId: $locked->id,
                newValues: ['refund_no' => $refund->payment_no, 'method' => $resolvedMethod, 'amount' => $amount],
                reason: $reason,
                actor: $actor
            );

            return $locked->fresh('items', 'payments');
        });
    }

    public function recalculateInvoice(Invoice $invoice, ?User $actor = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $actor) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            return $this->recalculate($locked, $actor);
        });
    }

    private function recalculate(Invoice $invoice, ?User $actor): Invoice
    {
        $subtotal = round((float) InvoiceItem::query()->where('invoice_id', $invoice->id)->sum('subtotal'), 2);
        $total = round(max(0, $subtotal - (float) $invoice->discount_amount), 2);

        $invoice->subtotal = $subtotal;
        $invoice->total_amount = $total;

        $covered = round((float) $invoice->paid_amount + (float) $invoice->deposit_amount, 2);
        if ($total > 0 && $covered >= $total - 0.01 && $invoice->status !== 'VOID') {
            $invoice->status = 'PAID';
            $invoice->settled_at = $invoice->settled_at ?? now();
        } elseif ($covered > 0 && $invoice->status !== 'VOID') {
            $invoice->status = 'PARTIAL';
        } elseif ($invoice->status !== 'VOID') {
            $invoice->status = 'OPEN';
        }

        $invoice->save();
        $this->recognizeDepositRevenueIfSettled($invoice, $actor);

        return $invoice->fresh('items', 'payments');
    }

    private function recognizeDepositRevenueIfSettled(Invoice $invoice, ?User $actor): void
    {
        if ($invoice->status !== 'PAID' || (float) $invoice->deposit_amount <= 0) {
            return;
        }

        $recognized = round(min((float) $invoice->deposit_amount, (float) $invoice->total_amount), 2);
        if ($recognized <= 0) {
            return;
        }

        $this->accounting->postJournal([
            'journal_date' => now()->toDateString(),
            'reference_type' => 'App\\Models\\Simrs\\InvoiceDepositSettlement',
            'reference_id' => $invoice->id,
            'description' => "Pengakuan Pendapatan Deposit {$invoice->invoice_no}",
            'prevent_duplicate' => true,
        ], [
            ['account_code' => '2101', 'debit' => $recognized, 'credit' => 0],
            ['account_code' => '4101', 'debit' => 0, 'credit' => $recognized],
        ], $actor);
    }
}
