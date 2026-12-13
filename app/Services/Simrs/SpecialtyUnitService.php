<?php

namespace App\Services\Simrs;

use App\Models\Doctor;
use App\Models\Simrs\MedicalServiceFee;
use App\Models\Simrs\QualitySafetyEvent;
use App\Models\Simrs\SpecialtyUnitRecord;
use App\Models\Simrs\Tariff;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class SpecialtyUnitService
{
    public const ALLOWED_UNITS = [
        'HEMODIALISA',
        'REHAB_MEDIK',
        'BDRS_DARAH',
        'PATOLOGI_ANATOMI',
        'GIZI_KLINIS',
        'CSSD',
        'AMBULANS',
        'FORENSIK',
    ];

    public function __construct(
        private readonly BillingService $billing,
        private readonly AuditTrailService $audit,
        private readonly DocumentNumberService $numbers,
    ) {}

    public function createRecord(Visit $visit, array $data, User $actor): SpecialtyUnitRecord
    {
        return DB::transaction(function () use ($visit, $data, $actor) {
            $lockedVisit = Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $unitType = strtoupper((string) ($data['unit_type'] ?? 'HEMODIALISA'));

            if (! in_array($unitType, self::ALLOWED_UNITS, true)) {
                throw new DomainException("Unit khusus '{$unitType}' tidak dikenali.", 422);
            }

            $tariff = ! empty($data['tariff_id']) ? Tariff::query()->find($data['tariff_id']) : null;
            $serviceName = trim((string) ($data['service_name'] ?? $tariff?->name ?? ''));
            if ($serviceName === '') {
                throw new DomainException('Nama layanan unit khusus wajib diisi.', 422);
            }

            $prefix = 'SPC-'.now()->format('Ymd').'-';
            $recordNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $last = SpecialtyUnitRecord::query()->where('record_no', 'like', $prefix.'%')->orderByDesc('id')->value('record_no');

                return DocumentNumberService::extractTrailingNumber($last, $prefix);
            });

            $record = SpecialtyUnitRecord::create([
                'record_no' => $recordNo,
                'visit_id' => $lockedVisit->id,
                'patient_id' => $lockedVisit->patient_id,
                'unit_type' => $unitType,
                'service_name' => $serviceName,
                'parameters_json' => is_array($data['parameters_json'] ?? null) ? $data['parameters_json'] : [],
                'status' => strtoupper((string) ($data['status'] ?? 'ORDERED')),
                'clinical_notes' => $data['clinical_notes'] ?? null,
                'tariff_id' => $tariff?->id,
                'performed_by' => $actor->id,
                'performed_at' => now(),
            ]);

            $price = $tariff ? (float) $tariff->price : (float) ($data['price'] ?? 0);
            if ($price > 0) {
                $invoice = $this->billing->ensureInvoiceForVisit($lockedVisit);
                $this->billing->addItem($invoice, [
                    'item_type' => 'ACTION',
                    'reference_key' => 'SPC-'.$recordNo,
                    'description' => "[{$unitType}] {$serviceName}",
                    'qty' => 1,
                    'unit_price' => $price,
                ], $actor);

                if ($lockedVisit->doctor_id) {
                    $doctor = Doctor::query()->find($lockedVisit->doctor_id);
                    $sharePct = (float) ($doctor?->service_fee_pct ?? 60.0);
                    MedicalServiceFee::create([
                        'doctor_id' => $lockedVisit->doctor_id,
                        'visit_id' => $lockedVisit->id,
                        'source_type' => $unitType,
                        'source_id' => $record->id,
                        'description' => "Jasa Pelayanan {$unitType}: {$serviceName}",
                        'gross_amount' => $price,
                        'share_pct' => $sharePct,
                        'fee_amount' => round($price * ($sharePct / 100), 2),
                        'status' => 'ACCRUED',
                        'earned_at' => now(),
                    ]);
                }
            }

            $this->audit->record(
                action: 'simrs.specialty_unit.recorded',
                module: 'specialty_unit',
                auditableType: SpecialtyUnitRecord::class,
                auditableId: $record->id,
                newValues: ['record_no' => $recordNo, 'unit_type' => $unitType, 'service_name' => $serviceName],
                actor: $actor
            );

            return $record->fresh(['visit', 'patient', 'tariff', 'performer']);
        });
    }

    public function completeRecord(SpecialtyUnitRecord $record, array $data, User $actor): SpecialtyUnitRecord
    {
        return DB::transaction(function () use ($record, $data, $actor) {
            $locked = SpecialtyUnitRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'COMPLETED') {
                throw new DomainException("Layanan {$locked->record_no} sudah selesai.", 422);
            }

            $locked->update([
                'status' => 'COMPLETED',
                'clinical_notes' => $data['clinical_notes'] ?? $locked->clinical_notes,
                'parameters_json' => is_array($data['parameters_json'] ?? null)
                    ? array_merge($locked->parameters_json ?? [], $data['parameters_json'])
                    : $locked->parameters_json,
                'performed_by' => $actor->id,
                'performed_at' => now(),
            ]);

            $this->audit->record(
                action: 'simrs.specialty_unit.completed',
                module: 'specialty_unit',
                auditableType: SpecialtyUnitRecord::class,
                auditableId: $locked->id,
                newValues: ['record_no' => $locked->record_no, 'status' => 'COMPLETED'],
                actor: $actor
            );

            return $locked->fresh(['visit', 'patient', 'performer']);
        });
    }

    public function reportQualityEvent(array $data, User $actor): QualitySafetyEvent
    {
        return DB::transaction(function () use ($data, $actor) {
            $prefix = 'QSE-'.now()->format('Ymd').'-';
            $eventNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $last = QualitySafetyEvent::query()->where('event_no', 'like', $prefix.'%')->orderByDesc('id')->value('event_no');

                return DocumentNumberService::extractTrailingNumber($last, $prefix);
            });

            $event = QualitySafetyEvent::create([
                'event_no' => $eventNo,
                'category' => strtoupper((string) ($data['category'] ?? 'IKP_KNC')),
                'unit' => trim((string) $data['unit']),
                'title' => trim((string) $data['title']),
                'severity' => strtoupper((string) ($data['severity'] ?? 'LOW')),
                'visit_id' => $data['visit_id'] ?? null,
                'description' => trim((string) $data['description']),
                'root_cause' => $data['root_cause'] ?? null,
                'corrective_action' => $data['corrective_action'] ?? null,
                'status' => 'OPEN',
                'reported_by' => $actor->id,
                'occurred_at' => now(),
            ]);

            $this->audit->record(
                action: 'simrs.quality.event_reported',
                module: 'quality_starkes',
                auditableType: QualitySafetyEvent::class,
                auditableId: $event->id,
                newValues: ['event_no' => $eventNo, 'category' => $event->category, 'severity' => $event->severity],
                actor: $actor
            );

            return $event->fresh(['reporter', 'visit']);
        });
    }

    public function resolveQualityEvent(QualitySafetyEvent $event, array $data, User $actor): QualitySafetyEvent
    {
        return DB::transaction(function () use ($event, $data, $actor) {
            $locked = QualitySafetyEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            $locked->update([
                'status' => 'CLOSED',
                'root_cause' => $data['root_cause'] ?? $locked->root_cause,
                'corrective_action' => $data['corrective_action'] ?? $locked->corrective_action,
                'resolved_at' => now(),
            ]);

            $this->audit->record(
                action: 'simrs.quality.event_resolved',
                module: 'quality_starkes',
                auditableType: QualitySafetyEvent::class,
                auditableId: $locked->id,
                newValues: ['event_no' => $locked->event_no, 'status' => 'CLOSED'],
                actor: $actor
            );

            return $locked->fresh(['reporter', 'visit']);
        });
    }

    /**
     * Monitor expiring or expired STR/SIP credentials across active doctors.
     *
     * @return array<int, array<string, mixed>>
     */
    public function credentialAlerts(): array
    {
        $cutoff = now()->addDays(90)->toDateString();
        $today = now()->toDateString();

        return Doctor::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function (Doctor $doc) use ($cutoff, $today) {
                $strExp = $doc->str_expires_at?->toDateString();
                $sipExp = $doc->sip_expires_at?->toDateString();
                $strStatus = ! $strExp ? 'UNSET' : ($strExp < $today ? 'EXPIRED' : ($strExp <= $cutoff ? 'EXPIRING_SOON' : 'VALID'));
                $sipStatus = ! $sipExp ? 'UNSET' : ($sipExp < $today ? 'EXPIRED' : ($sipExp <= $cutoff ? 'EXPIRING_SOON' : 'VALID'));

                return [
                    'doctor_id' => $doc->id,
                    'name' => $doc->name,
                    'specialization' => $doc->specialization,
                    'str_number' => $doc->str_number,
                    'str_expires_at' => $strExp,
                    'str_status' => $strStatus,
                    'sip_number' => $doc->sip_number,
                    'sip_expires_at' => $sipExp,
                    'sip_status' => $sipStatus,
                ];
            })
            ->values()
            ->all();
    }
}
