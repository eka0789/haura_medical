<?php

namespace App\Services\Simrs;

use App\Models\Simrs\Bed;
use App\Models\Simrs\BedTransfer;
use App\Models\Simrs\InpatientAdmission;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class InpatientService
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly AuditTrailService $audit,
        private readonly DocumentNumberService $numbers,
    ) {}

    public function admit(Visit $visit, int $bedId, string $careClass, User $actor, ?int $attendingDoctorId = null): InpatientAdmission
    {
        return DB::transaction(function () use ($visit, $bedId, $careClass, $actor, $attendingDoctorId) {
            $lockedVisit = Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();

            if (InpatientAdmission::query()->where('visit_id', $lockedVisit->id)->exists()) {
                throw new DomainException('Kunjungan ini sudah terdaftar pada rawat inap.', 422);
            }

            $bed = Bed::query()->with('room')->whereKey($bedId)->lockForUpdate()->firstOrFail();

            if ($bed->status !== 'AVAILABLE' || ! $bed->is_active) {
                throw new DomainException("Tempat tidur {$bed->code} tidak tersedia (status: {$bed->status}).", 422);
            }

            $bed->update(['status' => 'OCCUPIED']);

            $prefix = 'ADM-'.now()->format('Ymd').'-';
            $admissionNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $lastNo = InpatientAdmission::query()
                    ->where('admission_no', 'like', $prefix.'%')
                    ->orderByDesc('id')
                    ->value('admission_no');

                return DocumentNumberService::extractTrailingNumber($lastNo, $prefix);
            });

            $admission = InpatientAdmission::create([
                'admission_no' => $admissionNo,
                'visit_id' => $lockedVisit->id,
                'patient_id' => $lockedVisit->patient_id,
                'room_id' => $bed->room_id,
                'bed_id' => $bed->id,
                'attending_doctor_id' => $attendingDoctorId ?? $lockedVisit->doctor_id,
                'care_class' => $careClass,
                'status' => 'ADMITTED',
                'admitted_at' => now(),
                'admitted_by' => $actor->id,
            ]);

            $lockedVisit->update([
                'visit_type' => 'RANAP',
                'status' => 'IN_EXAMINATION',
            ]);

            $invoice = $this->billing->ensureInvoiceForVisit($lockedVisit);
            $this->billing->addItem($invoice, [
                'item_type' => 'ROOM',
                'reference_key' => 'ROOM-ADM-'.$admission->id,
                'description' => "Kamar {$bed->room->name} ({$careClass}) Hari Ke-1",
                'qty' => 1,
                'unit_price' => (float) ($bed->room->daily_rate ?? 300000),
            ], $actor);

            $this->audit->record(
                action: 'simrs.inpatient.admitted',
                module: 'inpatient',
                auditableType: InpatientAdmission::class,
                auditableId: $admission->id,
                newValues: [
                    'admission_no' => $admission->admission_no,
                    'bed_code' => $bed->code,
                    'care_class' => $careClass,
                ],
                actor: $actor
            );

            return $admission->fresh(['visit', 'patient', 'room', 'bed']);
        });
    }

    public function transferBed(InpatientAdmission $admission, int $newBedId, string $reason, User $actor): InpatientAdmission
    {
        return DB::transaction(function () use ($admission, $newBedId, $reason, $actor) {
            $lockedAdm = InpatientAdmission::query()->whereKey($admission->id)->lockForUpdate()->firstOrFail();

            if ($lockedAdm->status !== 'ADMITTED') {
                throw new DomainException('Pasien sudah dipulangkan, tidak dapat pindah tempat tidur.', 422);
            }

            if ($lockedAdm->bed_id === $newBedId) {
                throw new DomainException('Tempat tidur tujuan sama dengan tempat tidur saat ini.', 422);
            }

            // Lock beds in ascending ID order to prevent deadlocks on concurrent swaps
            $ids = [$lockedAdm->bed_id, $newBedId];
            sort($ids);
            $lockedBeds = Bed::query()->with('room')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $fromBed = $lockedBeds->get($lockedAdm->bed_id);
            $toBed = $lockedBeds->get($newBedId);

            if (! $toBed || $toBed->status !== 'AVAILABLE' || ! $toBed->is_active) {
                throw new DomainException('Tempat tidur tujuan tidak tersedia.', 422);
            }

            $fromBed?->update(['status' => 'AVAILABLE']);
            $toBed->update(['status' => 'OCCUPIED']);

            $lockedAdm->update([
                'room_id' => $toBed->room_id,
                'bed_id' => $toBed->id,
                'care_class' => $toBed->room->care_class,
            ]);

            BedTransfer::create([
                'inpatient_admission_id' => $lockedAdm->id,
                'from_bed_id' => $fromBed?->id ?? $lockedAdm->bed_id,
                'to_bed_id' => $toBed->id,
                'reason' => $reason,
                'transferred_by' => $actor->id,
                'transferred_at' => now(),
            ]);

            $this->audit->record(
                action: 'simrs.inpatient.bed_transferred',
                module: 'inpatient',
                auditableType: InpatientAdmission::class,
                auditableId: $lockedAdm->id,
                oldValues: ['bed_id' => $fromBed?->id],
                newValues: ['bed_id' => $toBed->id],
                reason: $reason,
                actor: $actor
            );

            return $lockedAdm->fresh(['room', 'bed', 'transfers']);
        });
    }

    public function discharge(InpatientAdmission $admission, array $data, User $actor): InpatientAdmission
    {
        return DB::transaction(function () use ($admission, $data, $actor) {
            $lockedAdm = InpatientAdmission::query()->whereKey($admission->id)->lockForUpdate()->firstOrFail();

            if ($lockedAdm->status !== 'ADMITTED') {
                throw new DomainException('Pasien sudah tidak berstatus ADMITTED.', 422);
            }

            $visit = $lockedAdm->visit()->with('insurer', 'invoice')->first();
            $invoice = $visit?->invoice;
            $isBpjs = strtoupper((string) $visit?->insurer?->code) === 'BPJS';
            $remaining = $invoice
                ? max(0, (float) $invoice->total_amount - (float) $invoice->paid_amount - (float) $invoice->deposit_amount)
                : 0.0;

            $forceOverride = ! empty($data['force_unpaid_override'])
                && $actor->hasAnyRole(['superadmin', 'admin_rs', 'kasir']);

            if (! $isBpjs && $remaining > 0.01 && ! $forceOverride) {
                throw new DomainException("Discharge ditolak: masih ada sisa tagihan Rp {$remaining} yang belum dilunasi di Kasir.", 422);
            }

            $disposition = strtoupper((string) ($data['disposition'] ?? 'PULANG'));
            $admStatus = $disposition === 'MENINGGAL' ? 'DECEASED' : 'DISCHARGED';

            $bed = Bed::query()->whereKey($lockedAdm->bed_id)->lockForUpdate()->first();
            $bed?->update(['status' => 'AVAILABLE']);

            $lockedAdm->update([
                'status' => $admStatus,
                'discharged_at' => now(),
                'discharge_disposition' => $disposition,
                'discharge_summary' => $data['discharge_summary'] ?? null,
                'discharged_by' => $actor->id,
            ]);

            $visit?->update([
                'status' => 'COMPLETED',
                'disposition' => $disposition,
                'completed_at' => now(),
            ]);

            $this->audit->record(
                action: 'simrs.inpatient.discharged',
                module: 'inpatient',
                auditableType: InpatientAdmission::class,
                auditableId: $lockedAdm->id,
                newValues: [
                    'status' => $admStatus,
                    'disposition' => $disposition,
                ],
                actor: $actor
            );

            return $lockedAdm->fresh(['visit', 'room', 'bed']);
        });
    }
}
