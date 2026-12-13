<?php

namespace App\Services\Simrs;

use App\Models\Simrs\DiagnosticOrder;
use App\Models\Simrs\InvoiceItem;
use App\Models\Simrs\Tariff;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class DiagnosticService
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly AuditTrailService $audit,
        private readonly DocumentNumberService $numbers,
    ) {}

    public function createOrder(Visit $visit, array $data, User $actor): DiagnosticOrder
    {
        return DB::transaction(function () use ($visit, $data, $actor) {
            $lockedVisit = Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedVisit->status, ['CANCELLED'], true)) {
                throw new DomainException('Kunjungan sudah dibatalkan, tidak dapat membuat permintaan penunjang.', 422);
            }

            $orderType = strtoupper((string) ($data['order_type'] ?? 'LAB'));
            if (! in_array($orderType, ['LAB', 'RADIOLOGY'], true)) {
                throw new DomainException('Jenis pemeriksaan harus LAB atau RADIOLOGY.', 422);
            }

            $priority = strtoupper((string) ($data['priority'] ?? 'ROUTINE'));
            if (! in_array($priority, ['ROUTINE', 'URGENT', 'STAT'], true)) {
                $priority = 'ROUTINE';
            }

            $tariff = ! empty($data['tariff_id'])
                ? Tariff::query()->find($data['tariff_id'])
                : null;

            $testName = trim((string) ($data['test_name'] ?? $tariff?->name ?? ''));
            if ($testName === '') {
                throw new DomainException('Nama pemeriksaan penunjang wajib diisi.', 422);
            }

            $docPrefix = ($orderType === 'RADIOLOGY' ? 'RAD' : 'LAB').'-'.now()->format('Ymd').'-';
            $orderNo = $this->numbers->next($docPrefix, 4, function () use ($docPrefix) {
                $lastNo = DiagnosticOrder::query()
                    ->where('order_no', 'like', $docPrefix.'%')
                    ->orderByDesc('id')
                    ->value('order_no');

                return DocumentNumberService::extractTrailingNumber($lastNo, $docPrefix);
            });

            $order = DiagnosticOrder::create([
                'order_no' => $orderNo,
                'visit_id' => $lockedVisit->id,
                'patient_id' => $lockedVisit->patient_id,
                'ordered_by' => $actor->id,
                'order_type' => $orderType,
                'priority' => $priority,
                'status' => 'ORDERED',
                'tariff_id' => $tariff?->id,
                'test_name' => $testName,
                'clinical_notes' => $data['clinical_notes'] ?? null,
                'is_critical' => false,
            ]);

            $price = $tariff ? (float) $tariff->price : (float) ($data['price'] ?? 0);
            if ($price > 0) {
                $invoice = $this->billing->ensureInvoiceForVisit($lockedVisit);
                $this->billing->addItem($invoice, [
                    'item_type' => $orderType,
                    'reference_key' => 'DIAG-'.$order->order_no,
                    'description' => ($orderType === 'RADIOLOGY' ? '[Radiologi] ' : '[Lab] ').$testName,
                    'qty' => 1,
                    'unit_price' => $price,
                ], $actor);
            }

            $this->audit->record(
                action: 'simrs.diagnostic.ordered',
                module: 'penunjang',
                auditableType: DiagnosticOrder::class,
                auditableId: $order->id,
                newValues: [
                    'order_no' => $order->order_no,
                    'order_type' => $orderType,
                    'priority' => $priority,
                    'test_name' => $testName,
                ],
                actor: $actor
            );

            return $order->fresh(['visit', 'patient', 'orderedBy', 'tariff']);
        });
    }

    public function submitResult(DiagnosticOrder $order, array $data, User $actor): DiagnosticOrder
    {
        return DB::transaction(function () use ($order, $data, $actor) {
            $locked = DiagnosticOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['VERIFIED', 'CANCELLED'], true)) {
                throw new DomainException("Order {$locked->order_no} berstatus {$locked->status} dan tidak dapat diubah lagi.", 422);
            }

            $items = [];
            $hasCriticalFlag = (bool) ($data['is_critical'] ?? false);

            foreach ($data['result_items'] ?? [] as $item) {
                $param = trim((string) ($item['parameter'] ?? ''));
                if ($param === '') {
                    continue;
                }
                $flag = strtoupper((string) ($item['flag'] ?? 'NORMAL'));
                if (! in_array($flag, ['NORMAL', 'HIGH', 'LOW', 'CRITICAL'], true)) {
                    $flag = 'NORMAL';
                }
                if ($flag === 'CRITICAL') {
                    $hasCriticalFlag = true;
                }
                $items[] = [
                    'parameter' => $param,
                    'value' => trim((string) ($item['value'] ?? '')),
                    'unit' => trim((string) ($item['unit'] ?? '')),
                    'reference_range' => trim((string) ($item['reference_range'] ?? '')),
                    'flag' => $flag,
                ];
            }

            $locked->update([
                'status' => 'COMPLETED',
                'result_summary' => $data['result_summary'] ?? null,
                'result_items' => $items,
                'is_critical' => $hasCriticalFlag,
                'critical_reported_at' => $hasCriticalFlag ? ($locked->critical_reported_at ?? now()) : null,
            ]);

            $this->audit->record(
                action: 'simrs.diagnostic.result_submitted',
                module: 'penunjang',
                auditableType: DiagnosticOrder::class,
                auditableId: $locked->id,
                newValues: [
                    'order_no' => $locked->order_no,
                    'status' => 'COMPLETED',
                    'is_critical' => $hasCriticalFlag,
                    'items_count' => count($items),
                ],
                actor: $actor
            );

            return $locked->fresh(['visit', 'patient', 'orderedBy', 'verifiedBy', 'tariff']);
        });
    }

    public function verifyResult(DiagnosticOrder $order, User $actor): DiagnosticOrder
    {
        return DB::transaction(function () use ($order, $actor) {
            $locked = DiagnosticOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'VERIFIED') {
                throw new DomainException("Hasil {$locked->order_no} sudah diverifikasi sebelumnya.", 422);
            }

            if (! in_array($locked->status, ['COMPLETED', 'RESULT_ENTERED'], true)) {
                throw new DomainException('Hasil penunjang harus berstatus COMPLETED / RESULT_ENTERED sebelum dapat diverifikasi & dikunci.', 422);
            }

            $locked->update([
                'status' => 'VERIFIED',
                'verified_by' => $actor->id,
                'verified_at' => now(),
            ]);

            $this->audit->record(
                action: 'simrs.diagnostic.verified',
                module: 'penunjang',
                auditableType: DiagnosticOrder::class,
                auditableId: $locked->id,
                newValues: [
                    'order_no' => $locked->order_no,
                    'status' => 'VERIFIED',
                    'verified_at' => $locked->verified_at?->toIso8601String(),
                ],
                actor: $actor
            );

            $visitForSync = $locked->visit;
            if ($visitForSync) {
                DB::afterCommit(function () use ($visitForSync, $actor) {
                    app(ClinicalBridgingService::class)->dispatchSatuSehatSync($visitForSync, 'diagnostic_verified', $actor);
                });
            }

            return $locked->fresh(['visit', 'patient', 'orderedBy', 'verifiedBy', 'tariff']);
        });
    }

    public function cancelOrder(DiagnosticOrder $order, string $reason, User $actor): DiagnosticOrder
    {
        return DB::transaction(function () use ($order, $reason, $actor) {
            $locked = DiagnosticOrder::query()->with('visit.invoice')->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['ORDERED', 'IN_PROGRESS'], true)) {
                throw new DomainException('Hanya order yang belum selesai yang dapat dibatalkan.', 422);
            }

            $locked->update(['status' => 'CANCELLED']);

            $invoice = $locked->visit?->invoice;
            if ($invoice && in_array($invoice->status, ['OPEN', 'PARTIAL'], true)) {
                $removed = InvoiceItem::query()
                    ->where('invoice_id', $invoice->id)
                    ->where('reference_key', 'DIAG-'.$locked->order_no)
                    ->delete();

                if ($removed > 0) {
                    $this->billing->recalculateInvoice($invoice, $actor);
                }
            }

            $this->audit->record(
                action: 'simrs.diagnostic.cancelled',
                module: 'penunjang',
                auditableType: DiagnosticOrder::class,
                auditableId: $locked->id,
                newValues: ['order_no' => $locked->order_no, 'status' => 'CANCELLED'],
                reason: $reason,
                actor: $actor
            );

            return $locked->fresh();
        });
    }
}
