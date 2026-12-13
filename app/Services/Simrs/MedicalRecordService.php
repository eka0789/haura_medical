<?php

namespace App\Services\Simrs;

use App\Models\Doctor;
use App\Models\Simrs\MedicalRecord;
use App\Models\Simrs\MedicalRecordAddendum;
use App\Models\Simrs\Tariff;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class MedicalRecordService
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly AuditTrailService $audit,
    ) {}

    public function saveSoap(Visit $visit, array $data, User $actor): MedicalRecord
    {
        return DB::transaction(function () use ($visit, $data, $actor) {
            $lockedVisit = Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $record = MedicalRecord::query()->where('visit_id', $lockedVisit->id)->lockForUpdate()->first();

            if ($record && $record->is_locked) {
                throw new DomainException('Rekam medis sudah disahkan dan dikunci. Gunakan mekanisme Addendum.', 422);
            }

            $attrs = [
                'patient_id' => $lockedVisit->patient_id,
                'doctor_id' => $data['doctor_id'] ?? $lockedVisit->doctor_id,
                'subjective' => $data['subjective'] ?? ($record?->subjective),
                'objective' => $data['objective'] ?? ($record?->objective),
                'assessment' => $data['assessment'] ?? ($record?->assessment),
                'plan' => $data['plan'] ?? ($record?->plan),
                'vital_signs' => $data['vital_signs'] ?? ($record?->vital_signs ?? []),
                'primary_icd10' => $data['primary_icd10'] ?? ($record?->primary_icd10),
                'primary_icd10_display' => $data['primary_icd10_display'] ?? ($record?->primary_icd10_display),
                'secondary_icd10' => $data['secondary_icd10'] ?? ($record?->secondary_icd10 ?? []),
                'procedures_icd9' => $data['procedures_icd9'] ?? ($record?->procedures_icd9 ?? []),
                'nursing_notes' => $data['nursing_notes'] ?? ($record?->nursing_notes),
                'allergy_notes' => $data['allergy_notes'] ?? ($record?->allergy_notes),
                'referral_note' => $data['referral_note'] ?? ($record?->referral_note),
                'informed_consent_signed' => (bool) ($data['informed_consent_signed'] ?? ($record?->informed_consent_signed ?? false)),
                'updated_by' => $actor->id,
            ];

            if (! $record) {
                $record = MedicalRecord::create(['visit_id' => $lockedVisit->id] + $attrs);
            } else {
                $record->update($attrs);
            }

            if (! empty($data['patient_allergies']) && is_array($data['patient_allergies'])) {
                $lockedVisit->patient->update(['allergies' => array_values($data['patient_allergies'])]);
            }

            if (! empty($data['triage_level']) && $lockedVisit->visit_type === 'IGD') {
                $lockedVisit->triage_level = $data['triage_level'];
            }
            if (! empty($data['disposition'])) {
                $lockedVisit->disposition = $data['disposition'];
            }
            if (in_array($lockedVisit->status, ['REGISTERED', 'TRIAGE'], true)) {
                $lockedVisit->status = $lockedVisit->visit_type === 'IGD' && ! empty($data['observation'])
                    ? 'OBSERVATION'
                    : 'IN_EXAMINATION';
            }
            $lockedVisit->save();

            // Auto-add doctor fee & procedure tariffs idempotently
            $invoice = $this->billing->ensureInvoiceForVisit($lockedVisit);
            $doctor = $record->doctor_id ? Doctor::query()->find($record->doctor_id) : null;
            if ($doctor && (float) $doctor->consultation_fee > 0) {
                $this->billing->addItem($invoice, [
                    'item_type' => 'DOCTOR',
                    'reference_key' => 'DOC-'.$lockedVisit->id,
                    'description' => 'Konsultasi '.$doctor->name,
                    'qty' => 1,
                    'unit_price' => (float) $doctor->consultation_fee,
                ], $actor);
            }

            foreach ($data['tariff_codes'] ?? [] as $code) {
                $tariff = Tariff::query()->where('code', $code)->first();
                if ($tariff) {
                    $this->billing->addItem($invoice, [
                        'item_type' => $tariff->category,
                        'reference_key' => 'TRF-'.$lockedVisit->id.'-'.$tariff->code,
                        'description' => $tariff->name,
                        'qty' => 1,
                        'unit_price' => (float) $tariff->price,
                    ], $actor);
                }
            }

            $this->audit->record(
                action: 'simrs.rme.saved',
                module: 'rme',
                auditableType: MedicalRecord::class,
                auditableId: $record->id,
                newValues: [
                    'visit_no' => $lockedVisit->visit_no,
                    'primary_icd10' => $record->primary_icd10,
                ],
                actor: $actor
            );

            return $record->fresh(['addendums', 'doctor', 'patient']);
        });
    }

    public function signAndLock(MedicalRecord $record, User $actor): MedicalRecord
    {
        return DB::transaction(function () use ($record, $actor) {
            $locked = MedicalRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_locked) {
                throw new DomainException('Rekam medis sudah disahkan sebelumnya.', 422);
            }

            if (empty(trim((string) $locked->subjective)) || empty(trim((string) $locked->objective)) || empty(trim((string) $locked->primary_icd10))) {
                throw new DomainException('Kelengkapan RME belum memenuhi syarat pengesahan (Subjective, Objective, dan Diagnosis Utama ICD-10 wajib diisi).', 422);
            }

            $signedAt = now();
            $signaturePayload = json_encode([
                'record_id' => $locked->id,
                'visit_id' => $locked->visit_id,
                'patient_id' => $locked->patient_id,
                'subjective' => $locked->subjective,
                'objective' => $locked->objective,
                'assessment' => $locked->assessment,
                'plan' => $locked->plan,
                'primary_icd10' => $locked->primary_icd10,
                'signed_by' => $actor->id,
                'signed_at' => $signedAt->toIso8601String(),
            ], JSON_UNESCAPED_UNICODE);

            $hash = hash('sha256', (string) $signaturePayload);

            $locked->update([
                'is_locked' => true,
                'signed_by' => $actor->id,
                'signed_at' => $signedAt,
                'electronic_signature_hash' => $hash,
            ]);

            $this->audit->record(
                action: 'simrs.rme.signed_and_locked',
                module: 'rme',
                auditableType: MedicalRecord::class,
                auditableId: $locked->id,
                newValues: [
                    'is_locked' => true,
                    'signature_hash' => substr($hash, 0, 16).'...',
                ],
                actor: $actor
            );

            $visitForSync = $locked->visit;
            if ($visitForSync) {
                DB::afterCommit(function () use ($visitForSync, $actor) {
                    app(ClinicalBridgingService::class)->dispatchSatuSehatSync($visitForSync, 'rme_signed', $actor);
                });
            }

            return $locked->fresh(['addendums', 'signer']);
        });
    }

    public function addAddendum(MedicalRecord $record, string $note, string $reason, User $actor): MedicalRecordAddendum
    {
        if (! $record->is_locked) {
            throw new DomainException('Addendum hanya dibuat untuk rekam medis yang sudah dikunci. Edit catatan utama secara langsung.', 422);
        }

        return DB::transaction(function () use ($record, $note, $reason, $actor) {
            $addendum = MedicalRecordAddendum::create([
                'medical_record_id' => $record->id,
                'author_id' => $actor->id,
                'author_name' => $actor->name,
                'reason' => $reason,
                'note' => $note,
                'created_at' => now(),
            ]);

            $this->audit->record(
                action: 'simrs.rme.addendum_added',
                module: 'rme',
                auditableType: MedicalRecordAddendum::class,
                auditableId: $addendum->id,
                newValues: ['medical_record_id' => $record->id],
                reason: $reason,
                actor: $actor
            );

            return $addendum;
        });
    }
}
