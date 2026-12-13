<?php

namespace App\Services\Simrs;

use App\Models\Simrs\InvoiceItem;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\MedicineBatch;
use App\Models\Simrs\Prescription;
use App\Models\Simrs\PrescriptionItem;
use App\Models\Simrs\PurchaseOrder;
use App\Models\Simrs\PurchaseOrderItem;
use App\Models\Simrs\StockMovement;
use App\Models\Simrs\StockTransfer;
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

    public function transferStock(int $medicineId, string $fromWarehouse, string $toWarehouse, int $qty, string $notes, User $actor): StockTransfer
    {
        $from = strtoupper(trim($fromWarehouse));
        $to = strtoupper(trim($toWarehouse));
        if ($from === $to) {
            throw new DomainException('Gudang asal dan tujuan mutasi tidak boleh sama.', 422);
        }
        if ($qty <= 0) {
            throw new DomainException('Jumlah mutasi stok harus lebih besar dari 0.', 422);
        }

        return DB::transaction(function () use ($medicineId, $from, $to, $qty, $notes, $actor) {
            $medicine = Medicine::query()->findOrFail($medicineId);
            $sourceBatches = MedicineBatch::query()
                ->where('medicine_id', $medicine->id)
                ->where('warehouse', $from)
                ->where('stock_qty', '>', 0)
                ->orderBy('expired_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $available = (int) $sourceBatches->sum('stock_qty');
            if ($available < $qty) {
                throw new DomainException("Stok {$medicine->name} di {$from} tidak mencukupi (tersedia {$available}, diminta {$qty}).", 422);
            }

            $prefix = 'TRF-'.now()->format('Ymd').'-';
            $transferNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $last = StockTransfer::query()->where('transfer_no', 'like', $prefix.'%')->orderByDesc('id')->value('transfer_no');

                return DocumentNumberService::extractTrailingNumber($last, $prefix);
            });

            $remaining = $qty;
            foreach ($sourceBatches as $src) {
                if ($remaining <= 0) {
                    break;
                }
                $move = min($remaining, (int) $src->stock_qty);
                $src->stock_qty -= $move;
                $src->save();
                $remaining -= $move;

                $dest = MedicineBatch::query()
                    ->where('medicine_id', $medicine->id)
                    ->where('batch_no', $src->batch_no)
                    ->where('warehouse', $to)
                    ->lockForUpdate()
                    ->first();

                if ($dest) {
                    $dest->stock_qty += $move;
                    $dest->save();
                } else {
                    $dest = MedicineBatch::create([
                        'medicine_id' => $medicine->id,
                        'supplier_id' => $src->supplier_id,
                        'batch_no' => $src->batch_no,
                        'expired_date' => $src->expired_date,
                        'stock_qty' => $move,
                        'cost_price' => $src->cost_price,
                        'warehouse' => $to,
                    ]);
                }

                StockMovement::create([
                    'medicine_id' => $medicine->id,
                    'medicine_batch_id' => $src->id,
                    'movement_type' => 'TRANSFER',
                    'qty_delta' => -$move,
                    'balance_after' => $src->stock_qty,
                    'reference_type' => StockTransfer::class,
                    'reference_id' => null,
                    'notes' => "Mutasi keluar {$transferNo} ke {$to}: {$notes}",
                    'user_id' => $actor->id,
                    'created_at' => now(),
                ]);

                StockMovement::create([
                    'medicine_id' => $medicine->id,
                    'medicine_batch_id' => $dest->id,
                    'movement_type' => 'TRANSFER',
                    'qty_delta' => $move,
                    'balance_after' => $dest->stock_qty,
                    'reference_type' => StockTransfer::class,
                    'reference_id' => null,
                    'notes' => "Mutasi masuk {$transferNo} dari {$from}: {$notes}",
                    'user_id' => $actor->id,
                    'created_at' => now(),
                ]);
            }

            $transfer = StockTransfer::create([
                'transfer_no' => $transferNo,
                'medicine_id' => $medicine->id,
                'from_warehouse' => $from,
                'to_warehouse' => $to,
                'qty' => $qty,
                'notes' => $notes,
                'transferred_by' => $actor->id,
                'transferred_at' => now(),
            ]);

            $this->audit->record(
                action: 'simrs.pharmacy.stock_transferred',
                module: 'pharmacy',
                auditableType: StockTransfer::class,
                auditableId: $transfer->id,
                newValues: ['transfer_no' => $transferNo, 'from' => $from, 'to' => $to, 'qty' => $qty],
                actor: $actor
            );

            return $transfer->fresh('medicine', 'transferredBy');
        });
    }

    public function createPurchaseOrder(array $data, User $actor): PurchaseOrder
    {
        if (empty($data['items']) || ! is_array($data['items'])) {
            throw new DomainException('PO wajib berisi minimal 1 item obat/alkes.', 422);
        }

        return DB::transaction(function () use ($data, $actor) {
            $prefix = 'PO-'.now()->format('Ymd').'-';
            $poNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $last = PurchaseOrder::query()->where('po_no', 'like', $prefix.'%')->orderByDesc('id')->value('po_no');

                return DocumentNumberService::extractTrailingNumber($last, $prefix);
            });

            $po = PurchaseOrder::create([
                'po_no' => $poNo,
                'supplier_id' => $data['supplier_id'],
                'warehouse' => strtoupper((string) ($data['warehouse'] ?? 'GUDANG_UTAMA')),
                'status' => 'ORDERED',
                'total_amount' => 0,
                'notes' => $data['notes'] ?? null,
                'ordered_by' => $actor->id,
            ]);

            $total = 0.0;
            foreach ($data['items'] as $row) {
                $med = Medicine::query()->findOrFail($row['medicine_id']);
                $qty = max(1, (int) $row['qty']);
                $cost = round((float) ($row['unit_cost'] ?? $med->cost_price), 2);
                $sub = round($qty * $cost, 2);
                $total += $sub;

                PurchaseOrderItem::create([
                    'purchase_order_id' => $po->id,
                    'medicine_id' => $med->id,
                    'qty' => $qty,
                    'unit_cost' => $cost,
                    'subtotal' => $sub,
                    'batch_no' => $row['batch_no'] ?? null,
                    'expired_date' => $row['expired_date'] ?? now()->addYear()->toDateString(),
                ]);
            }

            $po->update(['total_amount' => round($total, 2)]);

            $this->audit->record(
                action: 'simrs.pharmacy.po_created',
                module: 'pharmacy',
                auditableType: PurchaseOrder::class,
                auditableId: $po->id,
                newValues: ['po_no' => $poNo, 'total_amount' => $po->total_amount],
                actor: $actor
            );

            return $po->fresh(['supplier', 'items.medicine']);
        });
    }

    public function receivePurchaseOrder(PurchaseOrder $po, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $actor) {
            $locked = PurchaseOrder::query()->with('items.medicine')->whereKey($po->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'RECEIVED') {
                throw new DomainException("PO {$locked->po_no} sudah diterima sebelumnya.", 422);
            }

            foreach ($locked->items as $idx => $item) {
                $batchNo = $item->batch_no ?: ($locked->po_no.'-'.($idx + 1));
                $expDate = $item->expired_date?->toDateString() ?? now()->addYear()->toDateString();

                $this->receiveStock([
                    'medicine_id' => $item->medicine_id,
                    'supplier_id' => $locked->supplier_id,
                    'batch_no' => $batchNo,
                    'expired_date' => $expDate,
                    'qty' => $item->qty,
                    'cost_price' => (float) $item->unit_cost,
                    'warehouse' => $locked->warehouse,
                    'notes' => "Penerimaan PO {$locked->po_no}",
                ], $actor);
            }

            $locked->update([
                'status' => 'RECEIVED',
                'received_by' => $actor->id,
                'received_at' => now(),
            ]);

            return $locked->fresh(['supplier', 'items.medicine', 'receivedBy']);
        });
    }

    public function sipnapSummary(): array
    {
        $monitored = Medicine::query()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('is_narcotic', true)
                    ->orWhere('is_high_alert', true)
                    ->orWhere('is_lasa', true);
            })
            ->withSum('batches', 'stock_qty')
            ->orderBy('name')
            ->get();

        return [
            'narcotics_count' => $monitored->where('is_narcotic', true)->count(),
            'high_alert_count' => $monitored->where('is_high_alert', true)->count(),
            'lasa_count' => $monitored->where('is_lasa', true)->count(),
            'items' => $monitored,
        ];
    }
}
