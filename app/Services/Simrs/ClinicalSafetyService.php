<?php

namespace App\Services\Simrs;

use App\Models\Simrs\DiagnosticOrder;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\SbarHandover;
use App\Models\Simrs\StockMovement;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class ClinicalSafetyService
{
    public function createSbarHandover(Visit $visit, array $data, User $actor): SbarHandover
    {
        return DB::transaction(function () use ($visit, $data, $actor) {
            $tbakRequired = (bool) ($data['tbak_required'] ?? true);
            $tbakSlaHours = (int) config('simrs.safety.tbak_sla_hours', 24);

            $handover = SbarHandover::create([
                'visit_id' => $visit->id,
                'patient_id' => $visit->patient_id,
                'sender_id' => $actor->id,
                'receiver_id' => $data['receiver_id'] ?? null,
                'handover_type' => $data['handover_type'] ?? 'SHIFT_HANDOVER',
                'situation' => trim((string) $data['situation']),
                'background' => trim((string) $data['background']),
                'assessment' => trim((string) $data['assessment']),
                'recommendation' => trim((string) $data['recommendation']),
                'tbak_required' => $tbakRequired,
                'tbak_due_at' => $tbakRequired ? now()->addHours($tbakSlaHours) : null,
                'status' => $tbakRequired ? 'PENDING_TBAK' : 'COMPLETED',
            ]);

            AuditTrailService::record(
                action: 'simrs.safety.sbar_created',
                module: 'safety',
                auditableType: SbarHandover::class,
                auditableId: $handover->id,
                newValues: [
                    'visit_id' => $visit->id,
                    'handover_type' => $handover->handover_type,
                    'tbak_required' => $tbakRequired,
                ],
                actor: $actor
            );

            return $handover->fresh(['visit.patient', 'sender', 'receiver']);
        });
    }

    public function confirmTbak(SbarHandover $handover, string $readbackNotes, User $actor): SbarHandover
    {
        return DB::transaction(function () use ($handover, $readbackNotes, $actor) {
            $locked = SbarHandover::query()->whereKey($handover->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'CONFIRMED') {
                throw new DomainException('Komunikasi TBaK sudah dikonfirmasi sebelumnya.', 422);
            }

            if ($locked->sender_id === $actor->id && ! $actor->hasRole('superadmin')) {
                throw new DomainException('Konfirmasi TBaK (Tulis-Baca-Konfirmasi) harus dilakukan oleh penerima/DPJP lain (Separation of Duties).', 403);
            }

            $locked->update([
                'tbak_readback_notes' => trim($readbackNotes),
                'tbak_confirmed_by' => $actor->id,
                'tbak_confirmed_at' => now(),
                'status' => 'CONFIRMED',
            ]);

            AuditTrailService::record(
                action: 'simrs.safety.tbak_confirmed',
                module: 'safety',
                auditableType: SbarHandover::class,
                auditableId: $locked->id,
                newValues: ['confirmed_by' => $actor->id],
                actor: $actor
            );

            return $locked->fresh(['visit.patient', 'sender', 'receiver', 'tbakConfirmedBy']);
        });
    }

    public function acknowledgeCriticalOrder(DiagnosticOrder $order, array $data, User $actor): DiagnosticOrder
    {
        return DB::transaction(function () use ($order, $data, $actor) {
            $locked = DiagnosticOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->is_critical) {
                throw new DomainException('Order penunjang ini tidak ditandai sebagai nilai kritis.', 422);
            }

            if ($locked->critical_acknowledged_at !== null) {
                throw new DomainException('Nilai kritis sudah ditindaklanjuti sebelumnya.', 422);
            }

            $reportedAt = $locked->critical_reported_at ?? $locked->verified_at ?? $locked->updated_at ?? now();
            $ackAt = now();
            $slaMinutes = max(0, (int) $reportedAt->diffInMinutes($ackAt));

            $locked->update([
                'critical_reported_at' => $reportedAt,
                'critical_notified_to' => trim((string) ($data['notified_to'] ?? $actor->name)),
                'critical_acknowledged_by' => $actor->id,
                'critical_acknowledged_at' => $ackAt,
                'critical_sla_minutes' => $slaMinutes,
            ]);

            if (! empty($data['create_sbar'])) {
                SbarHandover::create([
                    'visit_id' => $locked->visit_id,
                    'patient_id' => $locked->patient_id,
                    'sender_id' => $actor->id,
                    'handover_type' => 'CRITICAL_VALUE',
                    'situation' => "Nilai kritis hasil {$locked->test_name} (Order {$locked->order_no}).",
                    'background' => (string) ($locked->result_summary ?: 'Lihat hasil penunjang terverifikasi.'),
                    'assessment' => trim((string) ($data['assessment'] ?? 'Memerlukan tindak lanjut klinis segera (< 30 menit).')),
                    'recommendation' => trim((string) ($data['recommendation'] ?? 'Lapor DPJP dan observasi tanda vital ketat.')),
                    'tbak_required' => true,
                    'tbak_due_at' => $ackAt->copy()->addHours((int) config('simrs.safety.tbak_sla_hours', 24)),
                    'status' => 'PENDING_TBAK',
                ]);
            }

            AuditTrailService::record(
                action: 'simrs.safety.critical_acknowledged',
                module: 'safety',
                auditableType: DiagnosticOrder::class,
                auditableId: $locked->id,
                newValues: [
                    'order_no' => $locked->order_no,
                    'critical_sla_minutes' => $slaMinutes,
                    'within_sla' => $slaMinutes <= (int) config('simrs.safety.critical_value_sla_minutes', 30),
                ],
                actor: $actor
            );

            return $locked->fresh(['visit', 'patient', 'criticalAcknowledgedBy']);
        });
    }

    /**
     * Build Kemenkes SIPNAP CSV rows for narcotic & psychotropic stock/dispensing.
     *
     * @return array<int, array<int, string|int|float>>
     */
    public function buildSipnapRows(): array
    {
        $narcotics = Medicine::query()
            ->with('batches')
            ->where(function ($q) {
                $q->where('is_narcotic', true)
                    ->orWhereIn('category', ['NARKOTIKA', 'PSIKOTROPIKA']);
            })
            ->orderBy('name')
            ->get();

        $rows = [[
            'Kode Obat',
            'Kode KFA',
            'Nama Obat',
            'Kategori',
            'Satuan',
            'Stok Awal / Tersedia',
            'Total Pemakaian Bulan Ini',
            'Total Penerimaan Bulan Ini',
        ]];

        $monthStart = now()->startOfMonth();

        foreach ($narcotics as $med) {
            $currentStock = (int) $med->batches->sum('stock_qty');
            $dispensed = (int) StockMovement::query()
                ->where('medicine_id', $med->id)
                ->where('movement_type', 'OUT')
                ->where('created_at', '>=', $monthStart)
                ->sum('qty');
            $received = (int) StockMovement::query()
                ->where('medicine_id', $med->id)
                ->where('movement_type', 'IN')
                ->where('created_at', '>=', $monthStart)
                ->sum('qty');

            $rows[] = [
                $med->code,
                (string) ($med->kfa_code ?? ''),
                $med->name,
                $med->category,
                $med->unit,
                $currentStock,
                abs($dispensed),
                $received,
            ];
        }

        return $rows;
    }
}
