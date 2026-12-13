<?php

namespace App\Services\Simrs;

use App\Models\Simrs\ClinicalAssessment;
use App\Models\Simrs\MedicalDocument;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class ClinicalAssessmentService
{
    public function __construct(
        private readonly AuditTrailService $audit,
        private readonly DocumentNumberService $numbers,
    ) {}

    /**
     * Compute Royal College of Physicians NEWS2 Early Warning Score deterministically.
     *
     * @return array{score: int, level: string, triggers: array<int, string>, recommendation: string}
     */
    public function calculateNews2Ews(array $vitals): array
    {
        $score = 0;
        $triggers = [];

        $rr = isset($vitals['respiratory_rate']) ? (int) $vitals['respiratory_rate'] : null;
        if ($rr !== null && $rr > 0) {
            if ($rr <= 8 || $rr >= 25) {
                $score += 3;
                $triggers[] = "RR kritis ({$rr}/mnt)";
            } elseif ($rr >= 21) {
                $score += 2;
                $triggers[] = "Takipnea ({$rr}/mnt)";
            } elseif ($rr <= 11) {
                $score += 1;
            }
        }

        $spo2 = isset($vitals['spo2']) ? (int) $vitals['spo2'] : null;
        if ($spo2 !== null && $spo2 > 0) {
            if ($spo2 <= 91) {
                $score += 3;
                $triggers[] = "Hipoksemia berat (SpO2 {$spo2}%)";
            } elseif ($spo2 <= 93) {
                $score += 2;
                $triggers[] = "Desaturasi (SpO2 {$spo2}%)";
            } elseif ($spo2 <= 95) {
                $score += 1;
            }
        }

        if (! empty($vitals['supplemental_o2'])) {
            $score += 2;
            $triggers[] = 'Terapi Oksigen Tambahan';
        }

        $temp = isset($vitals['temperature']) ? (float) $vitals['temperature'] : null;
        if ($temp !== null && $temp > 0) {
            if ($temp <= 35.0) {
                $score += 3;
                $triggers[] = "Hipotermia ({$temp}°C)";
            } elseif ($temp >= 39.1) {
                $score += 2;
                $triggers[] = "Hiperpireksia ({$temp}°C)";
            } elseif ($temp <= 36.0 || $temp >= 38.1) {
                $score += 1;
            }
        }

        $sbp = isset($vitals['bp_systolic']) ? (int) $vitals['bp_systolic'] : null;
        if ($sbp !== null && $sbp > 0) {
            if ($sbp <= 90 || $sbp >= 220) {
                $score += 3;
                $triggers[] = "Tekanan darah sistolik ekstrem ({$sbp} mmHg)";
            } elseif ($sbp <= 100) {
                $score += 2;
                $triggers[] = "Hipotensi relatif ({$sbp} mmHg)";
            } elseif ($sbp <= 110) {
                $score += 1;
            }
        }

        $hr = isset($vitals['heart_rate']) ? (int) $vitals['heart_rate'] : null;
        if ($hr !== null && $hr > 0) {
            if ($hr <= 40 || $hr >= 131) {
                $score += 3;
                $triggers[] = "Nadi kritis ({$hr}x/mnt)";
            } elseif ($hr >= 111) {
                $score += 2;
                $triggers[] = "Takikardia ({$hr}x/mnt)";
            } elseif ($hr <= 50 || $hr >= 91) {
                $score += 1;
            }
        }

        $avpu = strtoupper((string) ($vitals['avpu'] ?? 'A'));
        if ($avpu !== '' && $avpu !== 'A') {
            $score += 3;
            $triggers[] = "Penurunan kesadaran (AVPU: {$avpu})";
        }

        $level = match (true) {
            $score >= 7 => 'CRITICAL',
            $score >= 5 => 'HIGH',
            $score >= 1 => 'LOW',
            default => 'LOW',
        };

        $recommendation = match ($level) {
            'CRITICAL' => 'AKTIFKAN CODE BLUE / RESPON SEGERA DPJP & TIM ICU: monitor kontinu, pasang akses IV, siap rujuk ICU.',
            'HIGH' => 'Evaluasi segera oleh Dokter Jaga/DPJP dalam ≤ 15 menit dan tingkatkan frekuensi observasi tiap 1 jam.',
            default => $score >= 1
                ? 'Observasi ulang tanda vital tiap 4–6 jam oleh perawat.'
                : 'Kondisi stabil, lanjutkan pemantauan rutin sesuai standar bangsal.',
        };

        return [
            'score' => $score,
            'level' => $level,
            'triggers' => $triggers,
            'recommendation' => $recommendation,
        ];
    }

    public function recordAssessment(Visit $visit, array $data, User $actor): ClinicalAssessment
    {
        return DB::transaction(function () use ($visit, $data, $actor) {
            $lockedVisit = Visit::query()->whereKey($visit->id)->firstOrFail();
            $vitals = is_array($data['vitals_json'] ?? null) ? $data['vitals_json'] : [];
            $ews = $this->calculateNews2Ews($vitals);

            $assessment = ClinicalAssessment::create([
                'visit_id' => $lockedVisit->id,
                'patient_id' => $lockedVisit->patient_id,
                'inpatient_admission_id' => $data['inpatient_admission_id'] ?? $lockedVisit->inpatientAdmission?->id,
                'author_id' => $actor->id,
                'assessment_type' => strtoupper((string) ($data['assessment_type'] ?? 'AWAL_KEPERAWATAN')),
                'pain_score' => (int) ($data['pain_score'] ?? 0),
                'fall_risk_score' => (int) ($data['fall_risk_score'] ?? 0),
                'nutrition_score' => (int) ($data['nutrition_score'] ?? 0),
                'ews_score' => $ews['score'],
                'ews_level' => $ews['level'],
                'gcs_score' => isset($data['gcs_score']) ? (int) $data['gcs_score'] : null,
                'fluid_intake_ml' => isset($data['fluid_intake_ml']) ? (int) $data['fluid_intake_ml'] : null,
                'fluid_output_ml' => isset($data['fluid_output_ml']) ? (int) $data['fluid_output_ml'] : null,
                'ventilator_mode' => $data['ventilator_mode'] ?? null,
                'diet_order' => $data['diet_order'] ?? null,
                'vitals_json' => $vitals,
                'findings' => $data['findings'] ?? null,
                'recorded_at' => now(),
            ]);

            $this->audit->record(
                action: 'simrs.assessment.recorded',
                module: 'clinical_assessment',
                auditableType: ClinicalAssessment::class,
                auditableId: $assessment->id,
                newValues: [
                    'visit_no' => $lockedVisit->visit_no,
                    'assessment_type' => $assessment->assessment_type,
                    'ews_score' => $ews['score'],
                    'ews_level' => $ews['level'],
                ],
                actor: $actor
            );

            return $assessment->fresh(['author', 'patient']);
        });
    }

    public function issueDocument(Visit $visit, array $data, User $actor): MedicalDocument
    {
        return DB::transaction(function () use ($visit, $data, $actor) {
            $lockedVisit = Visit::query()->with('patient')->whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $docType = strtoupper((string) ($data['doc_type'] ?? 'GENERAL_CONSENT'));
            $allowed = [
                'GENERAL_CONSENT',
                'INFORMED_CONSENT',
                'RESUME_MEDIS',
                'SURAT_SAKIT',
                'SURAT_SEHAT',
                'SURAT_LAHIR',
                'SURAT_KEMATIAN',
                'RUJUKAN_SISRUTE',
            ];

            if (! in_array($docType, $allowed, true)) {
                throw new DomainException("Tipe dokumen medis '{$docType}' tidak valid.", 422);
            }

            $prefix = 'DOC-'.now()->format('Ymd').'-';
            $docNo = $this->numbers->next($prefix, 4, function () use ($prefix) {
                $lastNo = MedicalDocument::query()
                    ->where('doc_no', 'like', $prefix.'%')
                    ->orderByDesc('id')
                    ->value('doc_no');

                return DocumentNumberService::extractTrailingNumber($lastNo, $prefix);
            });

            $content = is_array($data['content_json'] ?? null) ? $data['content_json'] : [];
            $signedAt = now();
            $signerName = trim((string) ($data['signer_name'] ?? $actor->name));
            $signatureHash = hash_hmac('sha256', json_encode([
                'doc_no' => $docNo,
                'visit_id' => $lockedVisit->id,
                'doc_type' => $docType,
                'signer_name' => $signerName,
                'signed_at' => $signedAt->toIso8601String(),
                'content' => $content,
            ], JSON_UNESCAPED_UNICODE), (string) config('app.key'));

            $doc = MedicalDocument::create([
                'doc_no' => $docNo,
                'visit_id' => $lockedVisit->id,
                'patient_id' => $lockedVisit->patient_id,
                'doc_type' => $docType,
                'title' => trim((string) ($data['title'] ?? str_replace('_', ' ', $docType))),
                'content_json' => $content,
                'signer_name' => $signerName,
                'witness_name' => $data['witness_name'] ?? null,
                'signed_at' => $signedAt,
                'signature_hash' => $signatureHash,
                'created_by' => $actor->id,
            ]);

            if ($docType === 'GENERAL_CONSENT' && $lockedVisit->patient) {
                $lockedVisit->patient->update([
                    'general_consent_signed' => true,
                    'general_consent_at' => $signedAt,
                ]);
            }

            $this->audit->record(
                action: 'simrs.document.issued',
                module: 'medical_documents',
                auditableType: MedicalDocument::class,
                auditableId: $doc->id,
                newValues: ['doc_no' => $docNo, 'doc_type' => $docType],
                actor: $actor
            );

            return $doc->fresh(['patient', 'creator']);
        });
    }
}
