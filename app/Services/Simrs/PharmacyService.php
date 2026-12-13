<?php

namespace App\Services\Simrs;

use App\Models\Simrs\InvoiceItem;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\MedicineBatch;
use App\Models\Simrs\Prescription;
use App\Models\Simrs\PrescriptionItem;
use App\Models\Simrs\StockMovement;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class PharmacyService
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly AccountingService $accounting,
        private readonly AuditTrailService $audit,
        private readonly DocumentNumberService $numbers,
    ) {}

    public function receiveStock(array $data, User $actor): MedicineBatch
    {
        return DB::transaction(function () use ($data, $actor) {
            $medicine = Medicine::query()->findOrFail($data['medicine_id']);
            $qty = max(1, (int) $data['qty']);
            $warehouse = strtoupper((string) ($data['warehouse'] ?? 'DEPO_FARMASI'));
            $batchNo = trim((string) $data['batch_no']);
            $costPrice = round((float) ($data['cost_price'] ?? $medicine->cost_price), 2);

            $batch = MedicineBatch::query()
                ->where('medicine_id', $medicine->id)
                ->where('batch_no', $batchNo)
                ->where('warehouse', $warehouse)
                ->lockForUpdate()
                ->first();

            if ($batch) {
                $batch->stock_qty += $qty;
                $batch->expired_date = $data['expired_date'] ?? $batch->expired_date;
                $batch->cost_price = $costPrice;
                $batch->save();
            } else {
                $batch = MedicineBatch::create([
                    'medicine_id' => $medicine->id,
                    'supplier_id' => $data['supplier_id'] ?? null,
                    'batch_no' => $batchNo,
                    'expired_date' => $data['expired_date'],
                    'stock_qty' => $qty,
                    'cost_price' => $costPrice,
                    'warehouse' => $warehouse,
                ]);
            }

            StockMovement::create([
                'medicine_id' => $medicine->id,
                'medicine_batch_id' => $batch->id,
                'movement_type' => 'IN',
                'qty_delta' => $qty,
                'balance_after' => $batch->stock_qty,
                'reference_type' => MedicineBatch::class,
                'reference_id' => $batch->id,
                'notes' => $data['notes'] ?? "Penerimaan batch {$batchNo}",
                'user_id' => $actor->id,
                'created_at' => now(),
            ]);

            $totalValue = round($qty * $costPrice, 2);
            if ($totalValue > 0) {
                $this->accounting->postJournal([
                    'journal_date' => now()->toDateString(),
                    'reference_type' => MedicineBatch::class,
                    'reference_id' => $batch->id,
                    'description' => "Penerimaan Obat {$medicine->name} ({$batchNo})",
                ], [
                    ['account_code' => '1104', 'debit' => $totalValue, 'credit' => 0],
                    ['account_code' => '2102', 'debit' => 0, 'credit' => $totalValue],
                ], $actor);
            }

            $this->audit->record(
                action: 'simrs.pharmacy.stock_received',
                module: 'pharmacy',
                auditableType: MedicineBatch::class,
                auditableId: $batch->id,
                newValues: ['batch_no' => $batchNo, 'qty_added' => $qty, 'balance_after' => $batch->stock_qty],
                actor: $actor
            );

            return $batch->fresh('medicine', 'supplier');
        });
    }

    public function createPrescription(Visit $visit, array $items, User $actor, ?string $allergyOverrideReason = null): Prescription
    {
        if ($items === []) {
            throw new DomainException('Resep minimal berisi 1 item obat.', 422);
        }

        return DB::transaction(function () use ($visit, $items, $actor, $allergyOverrideReason) {
            $patient = $visit->patient()->firstOrFail();
            $patientAllergies = array_map(fn ($a) => strtolower(trim((string) $a)), $patient->allergies ?? []);

            $resolvedItems = [];
            foreach ($items as $item) {
                $medicine = Medicine::query()->findOrFail($item['medicine_id']);
                $tags = array_map(fn ($t) => strtolower(trim((string) $t)), $medicine->allergen_tags ?? []);
                $matched = array_values(array_intersect($patientAllergies, $tags));

                if ($matched !== [] && empty(trim((string) $allergyOverrideReason))) {
                    $label = implode(', ', $matched);
                    throw new DomainException("Peringatan Alergi Obat: pasien memiliki riwayat alergi [{$label}] terhadap {$medicine->name}. Isi alasan override klinis jika tetap meresepkan.", 422);
                }

                $qty = max(1, (int) $item['qty']);
                $price = (float) $medicine->sell_price;
                $resolvedItems[] = [
                    'medicine' => $medicine,
                    'qty' => $qty,
                    'dosage' => (string) ($item['dosage'] ?? '3x1 sehari'),
                    'unit_price' => $price,
                    'subtotal' => round($qty * $price, 2),
                ];
            }

            $prefix = 'RX-'.now()->format('Ymd').'-';
            $prescriptionNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $lastNo = Prescription::query()
                    ->where('prescription_no', 'like', $prefix.'%')
                    ->orderByDesc('id')
                    ->value('prescription_no');

                return DocumentNumberService::extractTrailingNumber($lastNo, $prefix);
            });

            $prescription = Prescription::create([
                'prescription_no' => $prescriptionNo,
                'visit_id' => $visit->id,
                'patient_id' => $visit->patient_id,
                'doctor_id' => $visit->doctor_id,
                'status' => 'ORDERED',
                'allergy_override_reason' => $allergyOverrideReason,
            ]);

            foreach ($resolvedItems as $line) {
                PrescriptionItem::create([
                    'prescription_id' => $prescription->id,
                    'medicine_id' => $line['medicine']->id,
                    'qty' => $line['qty'],
                    'dispensed_qty' => 0,
                    'dosage' => $line['dosage'],
                    'unit_price' => $line['unit_price'],
                    'subtotal' => $line['subtotal'],
                ]);
            }

            if (! in_array($visit->status, ['COMPLETED', 'CANCELLED'], true)) {
                $visit->update(['status' => 'PHARMACY']);
            }

            $this->audit->record(
                action: 'simrs.pharmacy.prescription_created',
                module: 'pharmacy',
                auditableType: Prescription::class,
                auditableId: $prescription->id,
                newValues: ['prescription_no' => $prescription->prescription_no, 'items_count' => count($resolvedItems)],
                reason: $allergyOverrideReason,
                actor: $actor
            );

            return $prescription->fresh(['items.medicine', 'visit']);
        });
    }

    public function dispense(Prescription $prescription, User $actor, string $warehouse = 'DEPO_FARMASI'): Prescription
    {
        return DB::transaction(function () use ($prescription, $actor, $warehouse) {
            $locked = Prescription::query()->with('items.medicine', 'visit')->whereKey($prescription->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'DISPENSED') {
                throw new DomainException("Resep {$locked->prescription_no} sudah didispensing sebelumnya (anti-double dispensing).", 422);
            }

            if ($locked->status === 'CANCELLED') {
                throw new DomainException('Resep yang sudah dibatalkan tidak dapat didispensing.', 422);
            }

            $invoice = $this->billing->ensureInvoiceForVisit($locked->visit);
            $totalCogs = 0.0;

            foreach ($locked->items as $item) {
                $needed = (int) $item->qty;
                // Strict FEFO: earliest valid expiry date first, locked for concurrency safety
                $batches = MedicineBatch::query()
                    ->where('medicine_id', $item->medicine_id)
                    ->where('warehouse', strtoupper($warehouse))
                    ->whereDate('expired_date', '>=', now()->toDateString())
                    ->where('stock_qty', '>', 0)
                    ->orderBy('expired_date')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $available = (int) $batches->sum('stock_qty');
                if ($available < $needed) {
                    throw new DomainException("Stok {$item->medicine->name} tidak mencukupi di {$warehouse} (butuh {$needed}, tersedia {$available}).", 422);
                }

                $remaining = $needed;
                foreach ($batches as $batch) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $take = min($remaining, (int) $batch->stock_qty);
                    $batch->stock_qty -= $take;
                    $batch->save();
                    $remaining -= $take;

                    $totalCogs += round($take * (float) $batch->cost_price, 2);

                    StockMovement::create([
                        'medicine_id' => $item->medicine_id,
                        'medicine_batch_id' => $batch->id,
                        'movement_type' => 'DISPENSE',
                        'qty_delta' => -$take,
                        'balance_after' => $batch->stock_qty,
                        'reference_type' => Prescription::class,
                        'reference_id' => $locked->id,
                        'notes' => "Dispense {$locked->prescription_no} (FEFO batch {$batch->batch_no})",
                        'user_id' => $actor->id,
                        'created_at' => now(),
                    ]);
                }

                $item->update(['dispensed_qty' => $needed]);

                $this->billing->addItem($invoice, [
                    'item_type' => 'MEDICINE',
                    'reference_key' => 'RX-'.$locked->id.'-'.$item->id,
                    'description' => "{$item->medicine->name} ({$item->dosage})",
                    'qty' => $needed,
                    'unit_price' => (float) $item->unit_price,
                ], $actor);
            }

            $locked->update([
                'status' => 'DISPENSED',
                'dispensed_by' => $actor->id,
                'dispensed_at' => now(),
            ]);

            if ($locked->visit && $locked->visit->visit_type === 'RAJAL' && $locked->visit->status === 'PHARMACY') {
                $locked->visit->update(['status' => 'BILLING']);
            }

            $totalCogs = round($totalCogs, 2);
            if ($totalCogs > 0) {
                $this->accounting->postJournal([
                    'journal_date' => now()->toDateString(),
                    'reference_type' => Prescription::class,
                    'reference_id' => $locked->id,
                    'description' => "HPP Pemakaian Obat Resep {$locked->prescription_no}",
                    'prevent_duplicate' => true,
                ], [
                    ['account_code' => '5101', 'debit' => $totalCogs, 'credit' => 0],
                    ['account_code' => '1104', 'debit' => 0, 'credit' => $totalCogs],
                ], $actor);
            }

            $this->audit->record(
                action: 'simrs.pharmacy.dispensed',
                module: 'pharmacy',
                auditableType: Prescription::class,
                auditableId: $locked->id,
                newValues: ['prescription_no' => $locked->prescription_no, 'status' => 'DISPENSED'],
                actor: $actor
            );

            if ($locked->visit) {
                $visitForSync = $locked->visit;
                DB::afterCommit(function () use ($visitForSync, $actor) {
                    app(ClinicalBridgingService::class)->dispatchSatuSehatSync($visitForSync, 'pharmacy_dispensed', $actor);
                });
            }

            return $locked->fresh(['items.medicine', 'visit.invoice']);
        });
    }

    public function returnDispensed(Prescription $prescription, string $reason, User $actor, string $warehouse = 'DEPO_FARMASI'): Prescription
    {
        return DB::transaction(function () use ($prescription, $reason, $actor, $warehouse) {
            $locked = Prescription::query()->with('items.medicine', 'visit.invoice')->whereKey($prescription->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'DISPENSED') {
                throw new DomainException('Hanya resep berstatus DISPENSED yang dapat diretur.', 422);
            }

            $dispenseMovements = StockMovement::query()
                ->where('reference_type', Prescription::class)
                ->where('reference_id', $locked->id)
                ->where('movement_type', 'DISPENSE')
                ->orderBy('id')
                ->get();

            $reversedCogs = 0.0;

            if ($dispenseMovements->isNotEmpty()) {
                foreach ($dispenseMovements as $mv) {
                    $qty = abs((int) $mv->qty_delta);
                    if ($qty <= 0) {
                        continue;
                    }
                    $batch = MedicineBatch::query()->whereKey($mv->medicine_batch_id)->lockForUpdate()->first();
                    if (! $batch) {
                        continue;
                    }
                    $batch->stock_qty += $qty;
                    $batch->save();

                    $reversedCogs += round($qty * (float) $batch->cost_price, 2);

                    StockMovement::create([
                        'medicine_id' => $mv->medicine_id,
                        'medicine_batch_id' => $batch->id,
                        'movement_type' => 'RETURN',
                        'qty_delta' => $qty,
                        'balance_after' => $batch->stock_qty,
                        'reference_type' => Prescription::class,
                        'reference_id' => $locked->id,
                        'notes' => "Retur resep {$locked->prescription_no} ke batch {$batch->batch_no}: {$reason}",
                        'user_id' => $actor->id,
                        'created_at' => now(),
                    ]);
                }
            } else {
                foreach ($locked->items as $item) {
                    $qty = (int) $item->dispensed_qty;
                    if ($qty <= 0) {
                        continue;
                    }
                    $batch = MedicineBatch::query()
                        ->where('medicine_id', $item->medicine_id)
                        ->where('warehouse', strtoupper($warehouse))
                        ->orderByDesc('expired_date')
                        ->lockForUpdate()
                        ->first();

                    if ($batch) {
                        $batch->stock_qty += $qty;
                        $batch->save();
                        $reversedCogs += round($qty * (float) $batch->cost_price, 2);

                        StockMovement::create([
                            'medicine_id' => $item->medicine_id,
                            'medicine_batch_id' => $batch->id,
                            'movement_type' => 'RETURN',
                            'qty_delta' => $qty,
                            'balance_after' => $batch->stock_qty,
                            'reference_type' => Prescription::class,
                            'reference_id' => $locked->id,
                            'notes' => "Retur resep {$locked->prescription_no}: {$reason}",
                            'user_id' => $actor->id,
                            'created_at' => now(),
                        ]);
                    }
                }
            }

            $reversedCogs = round($reversedCogs, 2);
            if ($reversedCogs > 0) {
                $this->accounting->postJournal([
                    'journal_date' => now()->toDateString(),
                    'reference_type' => 'App\\Models\\Simrs\\PrescriptionReturn',
                    'reference_id' => $locked->id,
                    'description' => "Reversal HPP Retur Obat Resep {$locked->prescription_no}",
                    'prevent_duplicate' => true,
                ], [
                    ['account_code' => '1104', 'debit' => $reversedCogs, 'credit' => 0],
                    ['account_code' => '5101', 'debit' => 0, 'credit' => $reversedCogs],
                ], $actor);
            }

            // Credit/remove medicine items from open invoice so patient is not billed for returned drugs
            $invoice = $locked->visit?->invoice;
            if ($invoice && in_array($invoice->status, ['OPEN', 'PARTIAL'], true)) {
                $removed = InvoiceItem::query()
                    ->where('invoice_id', $invoice->id)
                    ->where('reference_key', 'like', 'RX-'.$locked->id.'-%')
                    ->delete();

                if ($removed > 0) {
                    $this->billing->recalculateInvoice($invoice, $actor);
                }
            }

            $locked->update(['status' => 'RETURNED']);

            $this->audit->record(
                action: 'simrs.pharmacy.returned',
                module: 'pharmacy',
                auditableType: Prescription::class,
                auditableId: $locked->id,
                newValues: ['status' => 'RETURNED', 'reversed_cogs' => $reversedCogs],
                reason: $reason,
                actor: $actor
            );

            return $locked->fresh(['items.medicine', 'visit.invoice']);
        });
    }

    public function stockOpname(int $batchId, int $actualQty, string $notes, User $actor): MedicineBatch
    {
        if ($actualQty < 0) {
            throw new DomainException('Stok aktual opname tidak boleh negatif.', 422);
        }

        return DB::transaction(function () use ($batchId, $actualQty, $notes, $actor) {
            $batch = MedicineBatch::query()->with('medicine')->whereKey($batchId)->lockForUpdate()->firstOrFail();
            $delta = $actualQty - (int) $batch->stock_qty;
            $batch->stock_qty = $actualQty;
            $batch->save();

            $movement = StockMovement::create([
                'medicine_id' => $batch->medicine_id,
                'medicine_batch_id' => $batch->id,
                'movement_type' => 'OPNAME',
                'qty_delta' => $delta,
                'balance_after' => $actualQty,
                'reference_type' => MedicineBatch::class,
                'reference_id' => $batch->id,
                'notes' => $notes,
                'user_id' => $actor->id,
                'created_at' => now(),
            ]);

            $varianceValue = round(abs($delta) * (float) $batch->cost_price, 2);
            if ($delta !== 0 && $varianceValue > 0) {
                $lines = $delta > 0
                    ? [
                        ['account_code' => '1104', 'debit' => $varianceValue, 'credit' => 0],
                        ['account_code' => '5101', 'debit' => 0, 'credit' => $varianceValue],
                    ]
                    : [
                        ['account_code' => '5101', 'debit' => $varianceValue, 'credit' => 0],
                        ['account_code' => '1104', 'debit' => 0, 'credit' => $varianceValue],
                    ];

                $this->accounting->postJournal([
                    'journal_date' => now()->toDateString(),
                    'reference_type' => StockMovement::class,
                    'reference_id' => $movement->id,
                    'description' => "Penyesuaian Stok Opname {$batch->medicine->name} ({$batch->batch_no})",
                    'prevent_duplicate' => true,
                ], $lines, $actor);
            }

            $this->audit->record(
                action: 'simrs.pharmacy.stock_opname',
                module: 'pharmacy',
                auditableType: MedicineBatch::class,
                auditableId: $batch->id,
                newValues: ['delta' => $delta, 'balance_after' => $actualQty, 'variance_value' => $varianceValue],
                reason: $notes,
                actor: $actor
            );

            return $batch->fresh('medicine');
        });
    }

    public function alerts(): array
    {
        $lowStock = Medicine::query()
            ->where('is_active', true)
            ->withSum('batches', 'stock_qty')
            ->get()
            ->filter(fn (Medicine $m) => (int) ($m->batches_sum_stock_qty ?? 0) <= (int) $m->min_stock)
            ->values();

        $nearExpiry = MedicineBatch::query()
            ->with('medicine:id,code,name,unit')
            ->where('stock_qty', '>', 0)
            ->whereDate('expired_date', '<=', now()->addDays(60)->toDateString())
            ->orderBy('expired_date')
            ->get();

        return [
            'low_stock' => $lowStock,
            'near_expiry' => $nearExpiry,
        ];
    }
}
