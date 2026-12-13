<?php

namespace App\Services\Simrs;

use App\Models\Antrean;
use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\Patient;
use App\Models\Simrs\Tariff;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class PatientRegistrationService
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly AuditTrailService $audit,
        private readonly DocumentNumberService $numbers,
    ) {}

    public function createOrFindPatient(array $data, ?User $actor = null): Patient
    {
        return DB::transaction(function () use ($data, $actor) {
            $nik = ! empty($data['nik']) ? trim((string) $data['nik']) : null;

            if ($nik !== null) {
                $existing = Patient::query()->where('nik_hash', Patient::hashIdentifier($nik))->first();
                if ($existing) {
                    if (! empty($data['reject_if_nik_exists'])) {
                        throw new DomainException("Pasien dengan NIK {$nik} sudah terdaftar ({$existing->medical_record_no}).", 422);
                    }

                    return $existing;
                }
            }

            $prefix = 'RM-'.now()->format('Ym').'-';
            $noRm = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $lastRm = Patient::withTrashed()
                    ->where('medical_record_no', 'like', $prefix.'%')
                    ->orderByDesc('id')
                    ->value('medical_record_no');

                return DocumentNumberService::extractTrailingNumber($lastRm, $prefix);
            });

            $allergies = $data['allergies'] ?? [];
            if (is_string($allergies)) {
                $allergies = array_values(array_filter(array_map('trim', explode(',', $allergies))));
            }

            $patient = Patient::create([
                'medical_record_no' => $noRm,
                'nik' => $nik,
                'bpjs_no' => $data['bpjs_no'] ?? null,
                'name' => trim((string) ($data['name'] ?? 'Pasien Tanpa Identitas (IGD)')),
                'birth_date' => $data['birth_date'] ?? null,
                'gender' => $data['gender'] ?? 'unknown',
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'blood_type' => $data['blood_type'] ?? null,
                'allergies' => $allergies,
                'emergency_contact_name' => $data['emergency_contact_name'] ?? null,
                'emergency_contact_phone' => $data['emergency_contact_phone'] ?? null,
                'satusehat_patient_id' => $data['satusehat_patient_id'] ?? null,
                'is_unidentified' => (bool) ($data['is_unidentified'] ?? ($nik === null)),
                'birth_place' => $data['birth_place'] ?? null,
                'religion' => $data['religion'] ?? null,
                'marital_status' => $data['marital_status'] ?? null,
                'education' => $data['education'] ?? null,
                'occupation' => $data['occupation'] ?? null,
                'mother_name' => $data['mother_name'] ?? null,
                'nationality' => $data['nationality'] ?? 'WNI',
                'province_code' => $data['province_code'] ?? null,
                'regency_code' => $data['regency_code'] ?? null,
                'district_code' => $data['district_code'] ?? null,
                'village_code' => $data['village_code'] ?? null,
                'language_preference' => $data['language_preference'] ?? 'Indonesia',
            ]);

            $this->audit->record(
                action: 'simrs.patient.created',
                module: 'registration',
                auditableType: Patient::class,
                auditableId: $patient->id,
                newValues: [
                    'medical_record_no' => $patient->medical_record_no,
                    'is_unidentified' => $patient->is_unidentified,
                ],
                actor: $actor
            );

            return $patient;
        });
    }

    public function registerVisit(array $data, ?User $actor = null): Visit
    {
        return DB::transaction(function () use ($data, $actor) {
            $patient = isset($data['patient_id'])
                ? Patient::query()->findOrFail($data['patient_id'])
                : $this->createOrFindPatient($data, $actor);

            $visitType = strtoupper((string) ($data['visit_type'] ?? 'RAJAL'));
            $poliId = $data['poliklinik_id'] ?? null;
            $doctorId = $data['doctor_id'] ?? null;

            if ($visitType === 'IGD' && ! $poliId) {
                $poliId = Poliklinik::query()->where('code', 'IGD')->value('id');
            }

            // Anti double registration same day & same poli for outpatient visits
            if ($visitType === 'RAJAL' && $poliId && empty($data['allow_duplicate'])) {
                $dup = Visit::query()
                    ->where('patient_id', $patient->id)
                    ->where('poliklinik_id', $poliId)
                    ->whereDate('registered_at', now()->toDateString())
                    ->whereNotIn('status', ['COMPLETED', 'CANCELLED'])
                    ->first();

                if ($dup) {
                    throw new DomainException("Pasien sudah memiliki kunjungan aktif hari ini di poli tersebut ({$dup->visit_no}).", 422);
                }
            }

            $prefix = 'VST-'.now()->format('Ymd').'-';
            $visitNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $lastVisit = Visit::withTrashed()
                    ->where('visit_no', 'like', $prefix.'%')
                    ->orderByDesc('id')
                    ->value('visit_no');

                return DocumentNumberService::extractTrailingNumber($lastVisit, $prefix);
            });

            $queueNo = null;
            if ($visitType === 'RAJAL' && $poliId) {
                $poli = Poliklinik::query()->find($poliId);
                $doctor = $doctorId ? Doctor::query()->find($doctorId) : null;
                $todayCount = Visit::query()
                    ->where('poliklinik_id', $poliId)
                    ->whereDate('registered_at', now()->toDateString())
                    ->lockForUpdate()
                    ->count();
                $urutan = $todayCount + 1;
                $poliPrefix = strtoupper(substr($poli?->code ?? 'A', 0, 1));
                $queueNo = $poliPrefix.str_pad((string) $urutan, 3, '0', STR_PAD_LEFT);

                $isJkn = strtoupper((string) Insurer::query()->whereKey($data['insurer_id'] ?? null)->value('code')) === 'BPJS';

                // Sync to internal queue board (`antreans` table) matching Antrean::$fillable
                Antrean::create([
                    'kode_booking' => $visitNo,
                    'jenispasien' => $isJkn ? 'JKN' : 'NON JKN',
                    'nomorkartu' => $patient->bpjs_no,
                    'nik' => $patient->nik,
                    'nama_pasien' => $patient->name,
                    'nohp' => $patient->phone,
                    'kodepoli' => $poli?->bpjs_code ?? $poli?->code ?? 'INT',
                    'namapoli' => $poli?->name ?? 'Poliklinik',
                    'kodedokter' => $doctor?->bpjs_dpjp_code ?? $doctor?->code ?? '101',
                    'namadokter' => $doctor?->name ?? 'Dokter Poli',
                    'pasienbaru' => false,
                    'norm' => $patient->medical_record_no,
                    'tanggalperiksa' => now()->toDateString(),
                    'jampraktek' => $doctor?->practice_schedule ?? '08:00-12:00',
                    'jeniskunjungan' => 1,
                    'nomorantrean' => $queueNo,
                    'angkaantrean' => $urutan,
                    'status' => 'Check-In',
                    'nomor_sep' => $data['no_sep'] ?? null,
                    'sumber' => 'SIMRS',
                    'task3_waktu' => (int) round(microtime(true) * 1000),
                ]);
            }

            $status = $visitType === 'IGD' && ! empty($data['triage_level']) ? 'TRIAGE' : 'REGISTERED';

            $visit = Visit::create([
                'visit_no' => $visitNo,
                'patient_id' => $patient->id,
                'visit_type' => $visitType,
                'poliklinik_id' => $poliId,
                'doctor_id' => $doctorId,
                'insurer_id' => $data['insurer_id'] ?? Insurer::query()->where('code', 'UMUM')->value('id'),
                'status' => $status,
                'triage_level' => $visitType === 'IGD' ? ($data['triage_level'] ?? 'KUNING') : null,
                'queue_no' => $queueNo,
                'no_sep' => $data['no_sep'] ?? null,
                'chief_complaint' => $data['chief_complaint'] ?? null,
                'registered_at' => now(),
                'registered_by' => $actor?->id,
            ]);

            $invoice = $this->billing->ensureInvoiceForVisit($visit);
            $admTariffCode = $visitType === 'IGD' ? 'ADM-IGD' : 'ADM-RAJAL';
            $tariff = Tariff::query()->where('code', $admTariffCode)->first();
            $admPrice = $tariff ? (float) $tariff->price : ($visitType === 'IGD' ? 50000 : 25000);

            $this->billing->addItem($invoice, [
                'item_type' => 'ADMIN',
                'reference_key' => 'ADM-'.$visit->id,
                'description' => $tariff?->name ?? "Administrasi {$visitType}",
                'qty' => 1,
                'unit_price' => $admPrice,
            ], $actor);

            $this->audit->record(
                action: 'simrs.visit.registered',
                module: 'registration',
                auditableType: Visit::class,
                auditableId: $visit->id,
                newValues: [
                    'visit_no' => $visit->visit_no,
                    'visit_type' => $visit->visit_type,
                    'queue_no' => $visit->queue_no,
                ],
                actor: $actor
            );

            DB::afterCommit(function () use ($visit, $actor) {
                app(ClinicalBridgingService::class)->dispatchSatuSehatSync($visit, 'visit_registered', $actor);
            });

            return $visit->fresh(['patient', 'poliklinik', 'doctor', 'insurer', 'invoice']);
        });
    }

    public function transferPoli(Visit $visit, int $newPoliId, ?int $newDoctorId, string $reason, User $actor): Visit
    {
        return DB::transaction(function () use ($visit, $newPoliId, $newDoctorId, $reason, $actor) {
            $locked = Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['COMPLETED', 'CANCELLED'], true)) {
                throw new DomainException('Kunjungan yang sudah selesai atau dibatalkan tidak dapat dipindahkan.', 422);
            }

            $oldPoli = $locked->poliklinik_id;
            $locked->update([
                'poliklinik_id' => $newPoliId,
                'doctor_id' => $newDoctorId ?? $locked->doctor_id,
            ]);

            $this->audit->record(
                action: 'simrs.visit.poli_transferred',
                module: 'registration',
                auditableType: Visit::class,
                auditableId: $locked->id,
                oldValues: ['poliklinik_id' => $oldPoli],
                newValues: ['poliklinik_id' => $newPoliId],
                reason: $reason,
                actor: $actor
            );

            return $locked->fresh(['poliklinik', 'doctor']);
        });
    }

    public function cancelVisit(Visit $visit, string $reason, User $actor): Visit
    {
        return DB::transaction(function () use ($visit, $reason, $actor) {
            $locked = Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'COMPLETED') {
                throw new DomainException('Kunjungan yang sudah selesai tidak dapat dibatalkan.', 422);
            }

            $locked->update([
                'status' => 'CANCELLED',
                'cancelled_reason' => $reason,
            ]);

            if ($locked->invoice && (float) $locked->invoice->paid_amount <= 0 && $locked->invoice->status !== 'VOID') {
                $locked->invoice->update([
                    'status' => 'VOID',
                    'voided_by' => $actor->id,
                    'void_reason' => "Pembatalan kunjungan: {$reason}",
                ]);
            }

            $this->audit->record(
                action: 'simrs.visit.cancelled',
                module: 'registration',
                auditableType: Visit::class,
                auditableId: $locked->id,
                newValues: ['status' => 'CANCELLED'],
                reason: $reason,
                actor: $actor
            );

            return $locked->fresh();
        });
    }
}
