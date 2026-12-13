<?php

namespace App\Services\Simrs;

use App\Models\Doctor;
use App\Models\Simrs\MaternityDelivery;
use App\Models\Simrs\MedicalServiceFee;
use App\Models\Simrs\Surgery;
use App\Models\Simrs\Tariff;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SurgeryMaternityService
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly PatientRegistrationService $registration,
        private readonly AuditTrailService $audit,
        private readonly DocumentNumberService $numbers,
    ) {}

    public function scheduleSurgery(Visit $visit, array $data, User $actor): Surgery
    {
        return DB::transaction(function () use ($visit, $data, $actor) {
            $lockedVisit = Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();

            if ($lockedVisit->status === 'CANCELLED') {
                throw new DomainException('Kunjungan dibatalkan tidak dapat dijadwalkan operasi.', 422);
            }

            $prefix = 'IBS-'.now()->format('Ymd').'-';
            $surgeryNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $last = Surgery::query()->where('surgery_no', 'like', $prefix.'%')->orderByDesc('id')->value('surgery_no');

                return DocumentNumberService::extractTrailingNumber($last, $prefix);
            });

            $surgery = Surgery::create([
                'surgery_no' => $surgeryNo,
                'visit_id' => $lockedVisit->id,
                'patient_id' => $lockedVisit->patient_id,
                'inpatient_admission_id' => $lockedVisit->inpatientAdmission?->id,
                'operating_room' => trim((string) ($data['operating_room'] ?? 'OK-1')),
                'schedule_type' => strtoupper((string) ($data['schedule_type'] ?? 'ELEKTIF')),
                'procedure_name' => trim((string) $data['procedure_name']),
                'icd9cm_code' => $data['icd9cm_code'] ?? null,
                'surgeon_id' => $data['surgeon_id'] ?? $lockedVisit->doctor_id,
                'anesthesiologist_id' => $data['anesthesiologist_id'] ?? null,
                'anesthesia_type' => strtoupper((string) ($data['anesthesia_type'] ?? 'GENERAL')),
                'status' => 'SCHEDULED',
                'who_checklist' => [
                    'sign_in' => false,
                    'time_out' => false,
                    'sign_out' => false,
                ],
                'scheduled_at' => ! empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at']) : now()->addHour(),
                'tariff_id' => $data['tariff_id'] ?? null,
            ]);

            $this->audit->record(
                action: 'simrs.surgery.scheduled',
                module: 'ibs',
                auditableType: Surgery::class,
                auditableId: $surgery->id,
                newValues: [
                    'surgery_no' => $surgeryNo,
                    'operating_room' => $surgery->operating_room,
                    'procedure_name' => $surgery->procedure_name,
                ],
                actor: $actor
            );

            return $surgery->fresh(['visit', 'patient', 'surgeon', 'anesthesiologist', 'tariff']);
        });
    }

    public function updateWhoChecklist(Surgery $surgery, array $checklist, User $actor): Surgery
    {
        return DB::transaction(function () use ($surgery, $checklist, $actor) {
            $locked = Surgery::query()->whereKey($surgery->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['COMPLETED', 'CANCELLED'], true)) {
                throw new DomainException("Operasi {$locked->surgery_no} berstatus {$locked->status} dan tidak dapat diubah.", 422);
            }

            $current = is_array($locked->who_checklist) ? $locked->who_checklist : [];
            $next = [
                'sign_in' => (bool) ($checklist['sign_in'] ?? ($current['sign_in'] ?? false)),
                'time_out' => (bool) ($checklist['time_out'] ?? ($current['time_out'] ?? false)),
                'sign_out' => (bool) ($checklist['sign_out'] ?? ($current['sign_out'] ?? false)),
                'updated_by' => $actor->name,
                'updated_at' => now()->toIso8601String(),
            ];

            $nextStatus = $locked->status;
            if ($next['sign_in'] && $next['time_out'] && $locked->status === 'SCHEDULED') {
                $nextStatus = 'IN_PROGRESS';
                $locked->started_at = $locked->started_at ?? now();
            }

            $locked->who_checklist = $next;
            $locked->status = $nextStatus;
            $locked->save();

            $this->audit->record(
                action: 'simrs.surgery.who_checklist_updated',
                module: 'ibs',
                auditableType: Surgery::class,
                auditableId: $locked->id,
                newValues: $next,
                actor: $actor
            );

            return $locked->fresh(['visit', 'patient', 'surgeon', 'anesthesiologist', 'tariff']);
        });
    }

    public function completeSurgery(Surgery $surgery, array $data, User $actor): Surgery
    {
        return DB::transaction(function () use ($surgery, $data, $actor) {
            $locked = Surgery::query()->with(['visit', 'surgeon', 'tariff'])->whereKey($surgery->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'COMPLETED') {
                throw new DomainException("Laporan operasi {$locked->surgery_no} sudah diselesaikan.", 422);
            }

            $who = is_array($locked->who_checklist) ? $locked->who_checklist : [];
            if (empty($who['sign_in']) || empty($who['time_out']) || empty($who['sign_out'])) {
                throw new DomainException('WHO Surgical Safety Checklist (Sign-In, Time-Out, dan Sign-Out) wajib lengkap sebelum menyelesaikan operasi.', 422);
            }

            $locked->update([
                'status' => 'COMPLETED',
                'started_at' => $locked->started_at ?? now()->subHour(),
                'completed_at' => now(),
                'aldrete_score' => isset($data['aldrete_score']) ? (int) $data['aldrete_score'] : 9,
                'operative_report' => $data['operative_report'] ?? null,
                'anesthesia_notes' => $data['anesthesia_notes'] ?? null,
            ]);

            $tariff = $locked->tariff ?? (! empty($data['tariff_id']) ? Tariff::query()->find($data['tariff_id']) : null);
            $grossAmount = $tariff ? (float) $tariff->price : (float) ($data['fee_amount'] ?? 0);

            if ($grossAmount > 0 && $locked->visit) {
                $invoice = $this->billing->ensureInvoiceForVisit($locked->visit);
                $this->billing->addItem($invoice, [
                    'item_type' => 'ACTION',
                    'reference_key' => 'IBS-'.$locked->surgery_no,
                    'description' => '[IBS] '.$locked->procedure_name,
                    'qty' => 1,
                    'unit_price' => $grossAmount,
                ], $actor);

                if ($locked->surgeon_id) {
                    $surgeon = $locked->surgeon ?? Doctor::query()->find($locked->surgeon_id);
                    $sharePct = (float) ($surgeon?->service_fee_pct ?? 60.0);
                    MedicalServiceFee::create([
                        'doctor_id' => $locked->surgeon_id,
                        'visit_id' => $locked->visit_id,
                        'source_type' => 'SURGERY',
                        'source_id' => $locked->id,
                        'description' => "Jasa Medis Operator IBS: {$locked->procedure_name}",
                        'gross_amount' => $grossAmount,
                        'share_pct' => $sharePct,
                        'fee_amount' => round($grossAmount * ($sharePct / 100), 2),
                        'status' => 'ACCRUED',
                        'earned_at' => now(),
                    ]);
                }
            }

            $this->audit->record(
                action: 'simrs.surgery.completed',
                module: 'ibs',
                auditableType: Surgery::class,
                auditableId: $locked->id,
                newValues: [
                    'surgery_no' => $locked->surgery_no,
                    'status' => 'COMPLETED',
                    'aldrete_score' => $locked->aldrete_score,
                ],
                actor: $actor
            );

            return $locked->fresh(['visit', 'patient', 'surgeon', 'anesthesiologist', 'tariff']);
        });
    }

    public function recordDelivery(Visit $visit, array $data, User $actor): MaternityDelivery
    {
        return DB::transaction(function () use ($visit, $data, $actor) {
            $lockedVisit = Visit::query()->with('patient')->whereKey($visit->id)->lockForUpdate()->firstOrFail();

            $prefix = 'VK-'.now()->format('Ymd').'-';
            $deliveryNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $last = MaternityDelivery::query()->where('delivery_no', 'like', $prefix.'%')->orderByDesc('id')->value('delivery_no');

                return DocumentNumberService::extractTrailingNumber($last, $prefix);
            });

            $babyPatientId = null;
            if (! empty($data['register_newborn'])) {
                $motherName = $lockedVisit->patient?->name ?? 'Ibu';
                $baby = $this->registration->createOrFindPatient([
                    'name' => 'By. Ny. '.$motherName,
                    'gender' => in_array($data['baby_gender'] ?? '', ['male', 'female'], true) ? $data['baby_gender'] : 'unknown',
                    'birth_date' => now()->toDateString(),
                    'mother_name' => $motherName,
                    'is_unidentified' => false,
                ], $actor);
                $babyPatientId = $baby->id;
            }

            $delivery = MaternityDelivery::create([
                'delivery_no' => $deliveryNo,
                'visit_id' => $lockedVisit->id,
                'patient_id' => $lockedVisit->patient_id,
                'obstetrician_id' => $data['obstetrician_id'] ?? $lockedVisit->doctor_id,
                'gravida_para_abortus' => trim((string) $data['gravida_para_abortus']),
                'gestational_weeks' => isset($data['gestational_weeks']) ? (int) $data['gestational_weeks'] : null,
                'delivery_method' => strtoupper((string) ($data['delivery_method'] ?? 'SPONTAN')),
                'partograph_notes' => $data['partograph_notes'] ?? null,
                'delivery_at' => ! empty($data['delivery_at']) ? Carbon::parse($data['delivery_at']) : now(),
                'baby_gender' => $data['baby_gender'] ?? null,
                'baby_weight_grams' => isset($data['baby_weight_grams']) ? (int) $data['baby_weight_grams'] : null,
                'baby_length_cm' => isset($data['baby_length_cm']) ? (int) $data['baby_length_cm'] : null,
                'apgar_1m' => isset($data['apgar_1m']) ? (int) $data['apgar_1m'] : null,
                'apgar_5m' => isset($data['apgar_5m']) ? (int) $data['apgar_5m'] : null,
                'baby_patient_id' => $babyPatientId,
                'status' => 'COMPLETED',
                'complications' => $data['complications'] ?? null,
            ]);

            $tariff = Tariff::query()->where('code', 'VK-NORMAL')->first();
            if ($tariff && (float) $tariff->price > 0) {
                $invoice = $this->billing->ensureInvoiceForVisit($lockedVisit);
                $this->billing->addItem($invoice, [
                    'item_type' => 'ACTION',
                    'reference_key' => 'VK-'.$deliveryNo,
                    'description' => "[VK/PONEK] Persalinan {$delivery->delivery_method}",
                    'qty' => 1,
                    'unit_price' => (float) $tariff->price,
                ], $actor);
            }

            $this->audit->record(
                action: 'simrs.maternity.delivery_recorded',
                module: 'vk_ponek',
                auditableType: MaternityDelivery::class,
                auditableId: $delivery->id,
                newValues: [
                    'delivery_no' => $deliveryNo,
                    'delivery_method' => $delivery->delivery_method,
                    'baby_patient_id' => $babyPatientId,
                ],
                actor: $actor
            );

            return $delivery->fresh(['visit', 'patient', 'obstetrician', 'babyPatient']);
        });
    }
}
