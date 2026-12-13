<?php

namespace App\Services\Simrs;

use App\Models\Simrs\Bed;
use App\Models\Simrs\BedTransfer;
use App\Models\Simrs\CpptNote;
use App\Models\Simrs\InpatientAdmission;
use App\Models\Simrs\MedicationAdministration;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Carbon;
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
                'last_room_billed_date' => now()->toDateString(),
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

            $visit = $lockedAdm->visit()->with('insurer', 'invoice', 'patient')->first();
            $room = $lockedAdm->room;

            // Catch up any unbilled inpatient room days up to today before discharge settlement check
            if ($visit && $room && (float) $room->daily_rate > 0 && $lockedAdm->last_room_billed_date) {
                $today = now()->startOfDay();
                $cursor = $lockedAdm->last_room_billed_date->copy()->startOfDay()->addDay();
                $admittedDate = $lockedAdm->admitted_at ? $lockedAdm->admitted_at->copy()->startOfDay() : $today;
                $invoiceForCatchup = $this->billing->ensureInvoiceForVisit($visit);

                if (! in_array($invoiceForCatchup->status, ['PAID', 'VOID', 'REFUNDED'], true)) {
                    while ($cursor->lessThanOrEqualTo($today)) {
                        $dayNumber = $admittedDate->diffInDays($cursor) + 1;
                        $this->billing->addItem($invoiceForCatchup, [
                            'item_type' => 'ROOM',
                            'reference_key' => "ROOM-DAY-{$lockedAdm->id}-{$cursor->format('Ymd')}",
                            'description' => "Kamar {$room->name} ({$lockedAdm->care_class}) Hari Ke-{$dayNumber} ({$cursor->toDateString()})",
                            'qty' => 1,
                            'unit_price' => (float) $room->daily_rate,
                        ], $actor);
                        $lockedAdm->last_room_billed_date = $cursor->toDateString();
                        $cursor->addDay();
                    }
                    $lockedAdm->save();
                }
            }

            $invoice = $visit?->invoice?->fresh();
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
            $nextBedStatus = ! empty($data['require_cleaning']) ? 'CLEANING' : 'AVAILABLE';

            $bed = Bed::query()->whereKey($lockedAdm->bed_id)->lockForUpdate()->first();
            $bed?->update(['status' => $nextBedStatus]);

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
                    'bed_status' => $nextBedStatus,
                ],
                actor: $actor
            );

            if ($visit) {
                DB::afterCommit(function () use ($visit, $actor) {
                    app(ClinicalBridgingService::class)->dispatchSatuSehatSync($visit, 'inpatient_discharged', $actor);
                });
            }

            return $lockedAdm->fresh(['visit', 'room', 'bed']);
        });
    }

    public function markBedClean(Bed $bed, User $actor): Bed
    {
        return DB::transaction(function () use ($bed, $actor) {
            $locked = Bed::query()->whereKey($bed->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'CLEANING') {
                throw new DomainException("Tempat tidur {$locked->code} tidak berstatus CLEANING.", 422);
            }

            $locked->update(['status' => 'AVAILABLE']);

            $this->audit->record(
                action: 'simrs.inpatient.bed_cleaned',
                module: 'inpatient',
                auditableType: Bed::class,
                auditableId: $locked->id,
                oldValues: ['status' => 'CLEANING'],
                newValues: ['status' => 'AVAILABLE'],
                actor: $actor
            );

            return $locked->fresh('room');
        });
    }

    public function addCpptNote(Visit $visit, array $data, User $actor, ?InpatientAdmission $admission = null): CpptNote
    {
        return DB::transaction(function () use ($visit, $data, $actor, $admission) {
            $lockedVisit = Visit::query()->whereKey($visit->id)->firstOrFail();
            $profession = strtoupper((string) ($data['profession'] ?? 'DOKTER'));
            if (! in_array($profession, ['DOKTER', 'PERAWAT', 'APOTEKER', 'GIZI', 'FISIOTERAPI'], true)) {
                throw new DomainException('Profesi CPPT tidak valid.', 422);
            }

            $note = CpptNote::create([
                'visit_id' => $lockedVisit->id,
                'inpatient_admission_id' => $admission?->id ?? $lockedVisit->inpatientAdmission?->id,
                'patient_id' => $lockedVisit->patient_id,
                'author_id' => $actor->id,
                'profession' => $profession,
                'subjective' => $data['subjective'] ?? null,
                'objective' => $data['objective'] ?? null,
                'assessment' => $data['assessment'] ?? null,
                'plan' => $data['plan'] ?? null,
                'instruction' => $data['instruction'] ?? null,
            ]);

            $this->audit->record(
                action: 'simrs.cppt.created',
                module: 'inpatient',
                auditableType: CpptNote::class,
                auditableId: $note->id,
                newValues: [
                    'visit_id' => $lockedVisit->id,
                    'profession' => $profession,
                ],
                actor: $actor
            );

            return $note->fresh(['author', 'verifier']);
        });
    }

    public function verifyCpptByDpjp(CpptNote $note, User $actor): CpptNote
    {
        return DB::transaction(function () use ($note, $actor) {
            $locked = CpptNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();

            if ($locked->verified_at !== null) {
                throw new DomainException('Catatan CPPT ini sudah diverifikasi oleh DPJP.', 422);
            }

            $locked->update([
                'verified_by_dpjp_id' => $actor->id,
                'verified_at' => now(),
            ]);

            $this->audit->record(
                action: 'simrs.cppt.verified_by_dpjp',
                module: 'inpatient',
                auditableType: CpptNote::class,
                auditableId: $locked->id,
                newValues: ['verified_by_dpjp_id' => $actor->id],
                actor: $actor
            );

            return $locked->fresh(['author', 'verifier']);
        });
    }

    public function recordMedicationAdministration(InpatientAdmission $admission, array $data, User $actor): MedicationAdministration
    {
        return DB::transaction(function () use ($admission, $data, $actor) {
            $lockedAdm = InpatientAdmission::query()->whereKey($admission->id)->firstOrFail();

            if ($lockedAdm->status !== 'ADMITTED') {
                throw new DomainException('e-MAR hanya dapat dicatat untuk pasien rawat inap aktif (ADMITTED).', 422);
            }

            $status = strtoupper((string) ($data['status'] ?? 'GIVEN'));
            if (! in_array($status, ['GIVEN', 'HELD', 'REFUSED'], true)) {
                $status = 'GIVEN';
            }

            $emar = MedicationAdministration::create([
                'inpatient_admission_id' => $lockedAdm->id,
                'visit_id' => $lockedAdm->visit_id,
                'patient_id' => $lockedAdm->patient_id,
                'prescription_id' => $data['prescription_id'] ?? null,
                'medicine_name' => trim((string) $data['medicine_name']),
                'dose' => trim((string) $data['dose']),
                'route' => strtoupper((string) ($data['route'] ?? 'ORAL')),
                'scheduled_at' => ! empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at']) : null,
                'administered_at' => ! empty($data['administered_at']) ? Carbon::parse($data['administered_at']) : now(),
                'status' => $status,
                'administered_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
                'patient_barcode_scanned' => (bool) ($data['patient_barcode_scanned'] ?? false),
                'medicine_barcode_scanned' => (bool) ($data['medicine_barcode_scanned'] ?? false),
                'verified_five_rights' => (bool) ($data['verified_five_rights'] ?? false),
            ]);

            $this->audit->record(
                action: 'simrs.emar.recorded',
                module: 'inpatient',
                auditableType: MedicationAdministration::class,
                auditableId: $emar->id,
                newValues: [
                    'admission_no' => $lockedAdm->admission_no,
                    'medicine_name' => $emar->medicine_name,
                    'status' => $status,
                ],
                actor: $actor
            );

            return $emar->fresh(['administeredBy', 'prescription']);
        });
    }

    /**
     * Post daily inpatient room charges idempotently for all active ADMITTED patients.
     *
     * @return array{date: string, billed_count: int, skipped_count: int, total_amount: float}
     */
    public function billDailyRoomCharges(?CarbonInterface $forDate = null, ?User $actor = null): array
    {
        $targetDate = ($forDate ? Carbon::instance($forDate) : now())->startOfDay();
        $targetStr = $targetDate->toDateString();
        $refSuffix = $targetDate->format('Ymd');

        $billed = 0;
        $skipped = 0;
        $totalAmount = 0.0;

        $admissions = InpatientAdmission::query()
            ->with(['visit', 'room'])
            ->where('status', 'ADMITTED')
            ->orderBy('id')
            ->get();

        foreach ($admissions as $adm) {
            DB::transaction(function () use ($adm, $targetDate, $targetStr, $refSuffix, $actor, &$billed, &$skipped, &$totalAmount) {
                $locked = InpatientAdmission::query()->with(['visit', 'room'])->whereKey($adm->id)->lockForUpdate()->first();
                if (! $locked || $locked->status !== 'ADMITTED' || ! $locked->visit) {
                    $skipped++;

                    return;
                }

                $admittedDate = $locked->admitted_at ? $locked->admitted_at->copy()->startOfDay() : null;
                if ($admittedDate && $admittedDate->greaterThan($targetDate)) {
                    $skipped++;

                    return;
                }

                if ($locked->last_room_billed_date && $locked->last_room_billed_date->toDateString() >= $targetStr) {
                    $skipped++;

                    return;
                }

                $rate = (float) ($locked->room?->daily_rate ?? 0);
                if ($rate <= 0) {
                    $skipped++;

                    return;
                }

                $invoice = $this->billing->ensureInvoiceForVisit($locked->visit);
                if (in_array($invoice->status, ['PAID', 'VOID', 'REFUNDED'], true)) {
                    $skipped++;

                    return;
                }

                $dayNumber = $admittedDate ? ($admittedDate->diffInDays($targetDate) + 1) : 1;

                $this->billing->addItem($invoice, [
                    'item_type' => 'ROOM',
                    'reference_key' => "ROOM-DAY-{$locked->id}-{$refSuffix}",
                    'description' => "Kamar {$locked->room->name} ({$locked->care_class}) Hari Ke-{$dayNumber} ({$targetStr})",
                    'qty' => 1,
                    'unit_price' => $rate,
                ], $actor);

                $locked->update(['last_room_billed_date' => $targetStr]);

                $billed++;
                $totalAmount += $rate;
            });
        }

        if ($billed > 0) {
            $this->audit->record(
                action: 'simrs.inpatient.daily_room_billed',
                module: 'inpatient',
                auditableType: InpatientAdmission::class,
                auditableId: null,
                newValues: [
                    'date' => $targetStr,
                    'billed_count' => $billed,
                    'total_amount' => round($totalAmount, 2),
                ],
                actor: $actor
            );
        }

        return [
            'date' => $targetStr,
            'billed_count' => $billed,
            'skipped_count' => $skipped,
            'total_amount' => round($totalAmount, 2),
        ];
    }
}
