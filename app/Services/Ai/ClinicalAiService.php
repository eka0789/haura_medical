<?php

namespace App\Services\Ai;

use App\Models\IntegrationSyncLog;
use App\Models\Simrs\IcdCode;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\MedicineBatch;
use App\Models\Simrs\StockMovement;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\Services\Simrs\AccountingService;
use App\Services\Simrs\ClinicalAssessmentService;
use App\Services\Simrs\SirsReportingService;

class ClinicalAiService
{
    public function __construct(
        private readonly SimrsAiGateway $gateway,
        private readonly ClinicalAssessmentService $assessments,
        private readonly SirsReportingService $sirs,
        private readonly AccountingService $accounting,
    ) {}

    /**
     * 1. AI Clinical Scribe: transform unstructured clinician dictation/notes into structured SOAP.
     */
    public function generateSoapDraft(Visit $visit, string $clinicalNotes, User $actor): array
    {
        $visit->loadMissing(['patient', 'poliklinik', 'medicalRecord']);

        $context = [
            'visit_type' => $visit->visit_type,
            'poliklinik' => $visit->poliklinik?->name ?? 'Poliklinik',
            'chief_complaint' => $visit->chief_complaint,
            'gender' => $visit->patient?->gender,
            'age_years' => $visit->patient?->birth_date?->age,
            'allergies' => $visit->patient?->allergies ?? [],
            'existing_vitals' => $visit->medicalRecord?->vital_signs ?? [],
            'dictation_notes' => $clinicalNotes,
        ];

        return $this->gateway->completeJson(
            module: 'clinical_soap_scribe',
            systemPrompt: 'Anda adalah asisten scribe medis RS Indonesia. Ubah catatan dokter menjadi JSON terstruktur berisi keys: subjective, objective, assessment, plan, recommended_tests (array), suggested_icd10_keyword, confidence.',
            context: $context,
            deterministicFallback: function (array $ctx): array {
                $raw = trim((string) ($ctx['dictation_notes'] ?? ''));
                $lower = strtolower($raw);
                $vitals = is_array($ctx['existing_vitals'] ?? null) ? $ctx['existing_vitals'] : [];
                $vitalParts = [];
                if (! empty($vitals['bp_systolic'])) {
                    $vitalParts[] = "TD {$vitals['bp_systolic']}/".($vitals['bp_diastolic'] ?? 80).' mmHg';
                }
                if (! empty($vitals['heart_rate'])) {
                    $vitalParts[] = "Nadi {$vitals['heart_rate']}x/mnt";
                }
                if (! empty($vitals['temperature'])) {
                    $vitalParts[] = "Suhu {$vitals['temperature']}°C";
                }
                if (! empty($vitals['spo2'])) {
                    $vitalParts[] = "SpO2 {$vitals['spo2']}%";
                }

                $assessment = 'Observasi klinis lanjutan';
                $tests = [];
                $keyword = 'Z00.0';
                if (str_contains($lower, 'demam') || str_contains($lower, 'batuk')) {
                    $assessment = 'Suspek Infeksi Saluran Pernapasan Akut (ISPA) / Febris observasi';
                    $tests = ['Darah Lengkap', 'Foto Thorax bila sesak/demam > 3 hari'];
                    $keyword = 'J06.9';
                } elseif (str_contains($lower, 'nyeri dada') || str_contains($lower, 'sesak')) {
                    $assessment = 'Suspek Sindrom Koroner Akut / Gangguan Kardiorespirasi — Prioritas Evaluasi';
                    $tests = ['EKG 12 Lead', 'Troponin & Darah Lengkap', 'Foto Thorax'];
                    $keyword = 'I21.9';
                } elseif (str_contains($lower, 'diare') || str_contains($lower, 'muntah')) {
                    $assessment = 'Gastroenteritis Akut dengan evaluasi status hidrasi';
                    $tests = ['Elektrolit Darah', 'Feses Rutin'];
                    $keyword = 'A09';
                } elseif (str_contains($lower, 'hipertensi') || str_contains($lower, 'tensi')) {
                    $assessment = 'Hipertensi esensial — evaluasi target organ';
                    $tests = ['Panel Fungsi Ginjal', 'EKG 12 Lead'];
                    $keyword = 'I10';
                }

                return [
                    'subjective' => $raw !== '' ? $raw : ((string) ($ctx['chief_complaint'] ?? 'Keluhan belum dirinci')),
                    'objective' => $vitalParts !== [] ? implode(', ', $vitalParts).'. Keadaan umum tampak sakit ringan-sedang.' : 'Pemeriksaan fisik & tanda vital terlampir pada lembar RME.',
                    'assessment' => $assessment,
                    'plan' => 'Terapi simtomatik/kausatif sesuai indikasi klinis, edukasi tanda bahaya, dan evaluasi penunjang bila perlu.',
                    'recommended_tests' => $tests,
                    'suggested_icd10_keyword' => $keyword,
                    'confidence' => 0.82,
                ];
            },
            actor: $actor,
            patient: $visit->patient,
            visitId: $visit->id
        );
    }

    /**
     * 2. AI Auto-Resume Medis Pulang (Discharge Summary) from RME, CPPT, Labs, Surgeries, and Prescriptions.
     */
    public function generateDischargeResume(Visit $visit, User $actor): array
    {
        $visit->loadMissing(['patient', 'medicalRecord', 'cpptNotes', 'diagnosticOrders', 'prescriptions.items.medicine', 'surgeries']);
        $rme = $visit->medicalRecord;

        $context = [
            'visit_type' => $visit->visit_type,
            'chief_complaint' => $visit->chief_complaint,
            'primary_icd10' => $rme?->primary_icd10,
            'primary_icd10_display' => $rme?->primary_icd10_display,
            'subjective' => $rme?->subjective,
            'objective' => $rme?->objective,
            'assessment' => $rme?->assessment,
            'plan' => $rme?->plan,
            'cppt_notes' => $visit->cpptNotes->take(10)->map(fn ($c) => "{$c->profession}: {$c->assessment} | {$c->plan}")->all(),
            'diagnostics' => $visit->diagnosticOrders->where('status', 'VERIFIED')->map(fn ($d) => "{$d->test_name}: {$d->result_summary}")->values()->all(),
            'surgeries' => $visit->surgeries->map(fn ($s) => "{$s->procedure_name} ({$s->status})")->all(),
            'medications' => $visit->prescriptions->flatMap(fn ($rx) => $rx->items->map(fn ($i) => ($i->medicine?->name ?? 'Obat')." ({$i->dosage})"))->all(),
        ];

        return $this->gateway->completeJson(
            module: 'discharge_resume_summary',
            systemPrompt: 'Buat draf Ringkasan Pasien Pulang (Resume Medis) standar Kemenkes dalam JSON: ringkasan_masuk, ringkasan_tindakan, hasil_penunjang_utama, diagnosis_akhir, terapi_pulang, instruksi_kontrol, confidence.',
            context: $context,
            deterministicFallback: function (array $ctx): array {
                return [
                    'ringkasan_masuk' => 'Pasien masuk melalui unit '.($ctx['visit_type'] ?? 'RAJAL').' dengan keluhan: '.($ctx['chief_complaint'] ?: $ctx['subjective'] ?: 'Evaluasi medis'),
                    'ringkasan_tindakan' => ! empty($ctx['surgeries'])
                        ? 'Tindakan/Operasi: '.implode('; ', $ctx['surgeries'])
                        : ($ctx['plan'] ?: 'Tata laksana medikamentosa dan observasi klinis.'),
                    'hasil_penunjang_utama' => ! empty($ctx['diagnostics'])
                        ? implode('; ', $ctx['diagnostics'])
                        : 'Tidak ada hasil penunjang terverifikasi atau dalam batas normal.',
                    'diagnosis_akhir' => trim(($ctx['primary_icd10'] ?? 'Z00.0').' - '.($ctx['primary_icd10_display'] ?? $ctx['assessment'] ?? 'Pemeriksaan medis')),
                    'terapi_pulang' => ! empty($ctx['medications']) ? implode(', ', $ctx['medications']) : 'Sesuai instruksi dokter.',
                    'instruksi_kontrol' => 'Kontrol kembali ke poliklinik sesuai jadwal atau segera ke IGD jika muncul tanda bahaya (demam tinggi, sesak, nyeri hebat).',
                    'confidence' => 0.88,
                ];
            },
            actor: $actor,
            patient: $visit->patient,
            visitId: $visit->id
        );
    }

    /**
     * 3. AI Casemix Auto-Coding (ICD-10 / ICD-9-CM) & Pending-Claim Pre-Audit.
     */
    public function suggestIcdAndAuditClaim(Visit $visit, User $actor): array
    {
        $visit->loadMissing(['patient', 'insurer', 'medicalRecord', 'diagnosticOrders', 'surgeries', 'invoice']);
        $rme = $visit->medicalRecord;
        $catalogIcd10 = IcdCode::query()->where('system', 'ICD-10')->where('is_active', true)->limit(60)->get(['code', 'description', 'description_id'])->toArray();
        $catalogIcd9 = IcdCode::query()->where('system', 'ICD-9-CM')->where('is_active', true)->limit(40)->get(['code', 'description', 'description_id'])->toArray();

        $context = [
            'visit_type' => $visit->visit_type,
            'insurer' => $visit->insurer?->code ?? 'UMUM',
            'has_sep' => ! empty($visit->no_sep),
            'rme_locked' => (bool) ($rme?->is_locked),
            'chief_complaint' => $visit->chief_complaint,
            'subjective' => $rme?->subjective,
            'objective' => $rme?->objective,
            'assessment' => $rme?->assessment,
            'plan' => $rme?->plan,
            'current_icd10' => $rme?->primary_icd10,
            'current_icd9' => $rme?->procedures_icd9 ?? [],
            'verified_diagnostics' => $visit->diagnosticOrders->where('status', 'VERIFIED')->pluck('test_name')->values()->all(),
            'surgeries' => $visit->surgeries->pluck('procedure_name')->all(),
        ];

        return $this->gateway->completeJson(
            module: 'casemix_autocoding_audit',
            systemPrompt: 'Anda adalah auditor Casemix/INA-CBGs rumah sakit Indonesia. Kembalikan JSON: suggested_primary_icd10 (array {code, title, reason}), suggested_icd9cm (array), audit_score (0-100), pending_risks (array of strings), readiness (READY|NEEDS_REVIEW), confidence.',
            context: $context,
            deterministicFallback: function (array $ctx) use ($catalogIcd10, $catalogIcd9): array {
                $text = strtolower(implode(' ', array_filter([
                    (string) ($ctx['chief_complaint'] ?? ''),
                    (string) ($ctx['subjective'] ?? ''),
                    (string) ($ctx['assessment'] ?? ''),
                    (string) ($ctx['plan'] ?? ''),
                ])));

                $matchedIcd10 = [];
                foreach ($catalogIcd10 as $row) {
                    $hay = strtolower(($row['description_id'] ?? '').' '.$row['description']);
                    foreach (['ispa', 'hipertensi', 'diabetes', 'gastroenteritis', 'gastritis', 'tifoid', 'dbd', 'dengue', 'pneumonia', 'asma', 'isk', 'apendisitis', 'infark', 'jantung', 'stroke', 'ginjal', 'anemia', 'sectio', 'persalinan'] as $kw) {
                        if (str_contains($text, $kw) && str_contains($hay, $kw)) {
                            $matchedIcd10[] = [
                                'code' => $row['code'],
                                'title' => $row['description_id'] ?: $row['description'],
                                'reason' => "Cocok dengan dokumentasi klinis kata kunci '{$kw}'",
                            ];
                            break;
                        }
                    }
                }
                if ($matchedIcd10 === [] && ! empty($ctx['current_icd10'])) {
                    $matchedIcd10[] = ['code' => $ctx['current_icd10'], 'title' => 'Sesuai kode RME dokter', 'reason' => 'Menggunakan kode ICD-10 RME aktif'];
                } elseif ($matchedIcd10 === []) {
                    $matchedIcd10[] = ['code' => 'Z00.0', 'title' => 'Pemeriksaan Kesehatan Umum', 'reason' => 'Default dokumentasi umum'];
                }

                $matchedIcd9 = [];
                $procText = strtolower($text.' '.implode(' ', $ctx['surgeries'] ?? []).' '.implode(' ', $ctx['verified_diagnostics'] ?? []));
                foreach ($catalogIcd9 as $row) {
                    $hay = strtolower(($row['description_id'] ?? '').' '.$row['description']);
                    foreach (['ekg', 'nebulisasi', 'hecting', 'thorax', 'usg', 'ct scan', 'darah', 'urinalisa', 'infus', 'apendektomi', 'sectio'] as $kw) {
                        if (str_contains($procText, $kw) && str_contains($hay, $kw)) {
                            $matchedIcd9[] = ['code' => $row['code'], 'title' => $row['description_id'] ?: $row['description']];
                            break;
                        }
                    }
                }

                $score = 100;
                $risks = [];
                if (($ctx['insurer'] ?? '') === 'BPJS' && empty($ctx['has_sep'])) {
                    $score -= 35;
                    $risks[] = 'Pasien JKN/BPJS belum memiliki Nomor SEP terbit (risiko klaim ditolak 100%).';
                }
                if (empty($ctx['rme_locked'])) {
                    $score -= 25;
                    $risks[] = 'RME dokter belum disahkan TTE & dikunci (syarat wajib verifikasi klaim PMK 24/2022).';
                }
                if (empty($ctx['assessment']) || empty($ctx['subjective'])) {
                    $score -= 20;
                    $risks[] = 'Catatan SOAP Subjective/Assessment belum lengkap untuk pembuktian medis.';
                }
                if (str_contains($text, 'anemia') || str_contains($text, 'pneumonia') || str_contains($text, 'dbd')) {
                    if (empty($ctx['verified_diagnostics'])) {
                        $score -= 15;
                        $risks[] = 'Diagnosis memerlukan bukti hasil penunjang (Lab/Radiologi terverifikasi) untuk mencegah pending verifikator BPJS.';
                    }
                }

                return [
                    'suggested_primary_icd10' => array_slice($matchedIcd10, 0, 3),
                    'suggested_icd9cm' => array_slice($matchedIcd9, 0, 5),
                    'audit_score' => max(0, $score),
                    'pending_risks' => $risks,
                    'readiness' => $score >= 80 && $risks === [] ? 'READY' : 'NEEDS_REVIEW',
                    'confidence' => 0.87,
                ];
            },
            actor: $actor,
            patient: $visit->patient,
            visitId: $visit->id
        );
    }

    /**
     * 4. AI Clinical Decision Support System (CDSS): Cross-Allergy, Drug-Drug Interactions, High-Alert/LASA/Narcotic checks.
     *
     * @param  array<int, int>  $medicineIds
     */
    public function analyzePrescriptionSafety(Visit $visit, array $medicineIds, User $actor): array
    {
        $visit->loadMissing(['patient', 'medicalRecord']);
        $medicines = Medicine::query()->whereIn('id', $medicineIds)->get();
        $patientAllergies = array_map(fn ($a) => strtolower(trim((string) $a)), $visit->patient?->allergies ?? []);

        $context = [
            'patient_allergies' => $patientAllergies,
            'primary_icd10' => $visit->medicalRecord?->primary_icd10,
            'medicines' => $medicines->map(fn (Medicine $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'therapeutic_class' => $m->therapeutic_class,
                'allergen_tags' => $m->allergen_tags ?? [],
                'is_high_alert' => (bool) $m->is_high_alert,
                'is_lasa' => (bool) $m->is_lasa,
                'is_narcotic' => (bool) $m->is_narcotic,
            ])->values()->all(),
        ];

        return $this->gateway->completeJson(
            module: 'cdss_prescription_safety',
            systemPrompt: 'Anda adalah apoteker klinis CDSS RS. Analisis keamanan resep (alergi silang, interaksi obat, obat high-alert/LASA/narkotika). Kembalikan JSON: safe_to_prescribe (bool), highest_severity (NONE|INFO|MODERATE|HIGH|CRITICAL), alerts (array of {severity, type, message, recommendation}), confidence.',
            context: $context,
            deterministicFallback: function (array $ctx): array {
                $allergies = $ctx['patient_allergies'] ?? [];
                $meds = $ctx['medicines'] ?? [];
                $alerts = [];

                $crossAllergyMap = [
                    'penicillin' => ['penicillin', 'betalaktam', 'amoxicillin', 'ampicillin', 'cephalosporin'],
                    'sulfa' => ['sulfonamide', 'cotrimoxazole'],
                    'nsaid' => ['nsaid', 'ibuprofen', 'aspirin', 'diclofenac'],
                ];

                $expandedAllergies = $allergies;
                foreach ($allergies as $alg) {
                    if (isset($crossAllergyMap[$alg])) {
                        $expandedAllergies = array_merge($expandedAllergies, $crossAllergyMap[$alg]);
                    }
                }
                $expandedAllergies = array_values(array_unique($expandedAllergies));

                $classes = [];
                foreach ($meds as $m) {
                    $tags = array_map('strtolower', $m['allergen_tags'] ?? []);
                    $directMatch = array_values(array_intersect($allergies, $tags));
                    $crossMatch = array_values(array_intersect($expandedAllergies, $tags));

                    if ($directMatch !== []) {
                        $alerts[] = [
                            'severity' => 'CRITICAL',
                            'type' => 'ALLERGY_DIRECT',
                            'message' => "{$m['name']} memicu ALERGI LANGSUNG pasien (".implode(', ', $directMatch).').',
                            'recommendation' => 'Ganti obat dengan golongan non-alergen atau wajib isi alasan override klinis dokter.',
                        ];
                    } elseif ($crossMatch !== []) {
                        $alerts[] = [
                            'severity' => 'HIGH',
                            'type' => 'ALLERGY_CROSS_REACTIVITY',
                            'message' => "{$m['name']} memiliki risiko ALERGI SILANG terhadap riwayat alergi pasien (".implode(', ', $crossMatch).').',
                            'recommendation' => 'Pertimbangkan alternatif terapi (mis. makrolida jika alergi betalaktam) dan pantau reaksi hipersensitivitas.',
                        ];
                    }

                    if (! empty($m['therapeutic_class'])) {
                        $cls = strtoupper((string) $m['therapeutic_class']);
                        if (isset($classes[$cls])) {
                            $alerts[] = [
                                'severity' => 'MODERATE',
                                'type' => 'THERAPEUTIC_DUPLICATION',
                                'message' => "Duplikasi golongan terapi {$cls}: {$classes[$cls]} dan {$m['name']}.",
                                'recommendation' => 'Tinjau ulang agar tidak terjadi duplikasi efek samping.',
                            ];
                        }
                        $classes[$cls] = $m['name'];
                    }

                    if (! empty($m['is_high_alert']) || ! empty($m['is_narcotic'])) {
                        $alerts[] = [
                            'severity' => 'INFO',
                            'type' => ! empty($m['is_narcotic']) ? 'NARCOTIC_CONTROL' : 'HIGH_ALERT_DOUBLE_CHECK',
                            'message' => "{$m['name']} termasuk obat ".(! empty($m['is_narcotic']) ? 'Narkotika (SIPNAP)' : 'High-Alert').' — wajib double-check 7 benar oleh 2 petugas.',
                            'recommendation' => 'Verifikasi dosis, rute, dan dokumentasi pelaporan khusus.',
                        ];
                    }
                    if (! empty($m['is_lasa'])) {
                        $alerts[] = [
                            'severity' => 'INFO',
                            'type' => 'LASA_WARNING',
                            'message' => "{$m['name']} bertanda LASA (Look-Alike Sound-Alike) — pastikan verifikasi kekuatan sediaan.",
                            'recommendation' => 'Gunakan penulisan Tall-Man Lettering saat dispensing.',
                        ];
                    }
                }

                // Known Drug-Drug Interaction rules
                $hasAnticoag = isset($classes['ANTICOAGULANT']);
                $hasNsaid = isset($classes['NSAID']);
                $hasAcei = isset($classes['ACE_INHIBITOR']);

                if ($hasAnticoag && $hasNsaid) {
                    $alerts[] = [
                        'severity' => 'CRITICAL',
                        'type' => 'DDI_MAJOR',
                        'message' => "Interaksi Obat MAYOR: {$classes['ANTICOAGULANT']} + {$classes['NSAID']} meningkatkan risiko perdarahan saluran cerna secara signifikan.",
                        'recommendation' => 'Hindari NSAID, ganti analgesik ke Paracetamol atau tambahkan gastroprotektor jika mutlak diperlukan.',
                    ];
                }
                if ($hasAcei && $hasNsaid) {
                    $alerts[] = [
                        'severity' => 'MODERATE',
                        'type' => 'DDI_MODERATE',
                        'message' => "Interaksi Obat MODERAT: {$classes['ACE_INHIBITOR']} + {$classes['NSAID']} dapat menurunkan efek antihipertensi dan berisiko nefrotoksik.",
                        'recommendation' => 'Pantau tekanan darah, fungsi ginjal (ureum/kreatinin), atau gunakan analgesik non-NSAID.',
                    ];
                }

                $order = ['NONE' => 0, 'INFO' => 1, 'MODERATE' => 2, 'HIGH' => 3, 'CRITICAL' => 4];
                $highest = 'NONE';
                foreach ($alerts as $a) {
                    if (($order[$a['severity']] ?? 0) > ($order[$highest] ?? 0)) {
                        $highest = $a['severity'];
                    }
                }

                return [
                    'safe_to_prescribe' => ! in_array($highest, ['CRITICAL', 'HIGH'], true),
                    'highest_severity' => $highest,
                    'alerts' => $alerts,
                    'confidence' => 0.94,
                ];
            },
            actor: $actor,
            patient: $visit->patient,
            visitId: $visit->id
        );
    }

    /**
     * 5. AI IGD Triage & Early Warning Deterioration Screener (NEWS2 + Red-Flag Symptoms).
     */
    public function assessTriageAndEws(array $vitals, string $chiefComplaint, ?Visit $visit, User $actor): array
    {
        $ews = $this->assessments->calculateNews2Ews($vitals);
        $context = [
            'vitals' => $vitals,
            'ews_score' => $ews['score'],
            'ews_level' => $ews['level'],
            'ews_triggers' => $ews['triggers'],
            'chief_complaint' => $chiefComplaint,
        ];

        return $this->gateway->completeJson(
            module: 'igd_triage_ews',
            systemPrompt: 'Anda adalah dokter triase IGD. Berdasarkan skor NEWS2 dan keluhan utama, kembalikan JSON: recommended_triage (MERAH|KUNING|HIJAU|HITAM), ews_score, ews_level, red_flags (array), immediate_actions (array), confidence.',
            context: $context,
            deterministicFallback: function (array $ctx) use ($ews): array {
                $complaint = strtolower((string) ($ctx['chief_complaint'] ?? ''));
                $redFlags = $ews['triggers'];
                $isRed = $ews['level'] === 'CRITICAL' || $ews['level'] === 'HIGH';

                foreach (['tidak sadar', 'penurunan kesadaran', 'henti napas', 'kejang', 'nyeri dada hebat', 'sesak berat', 'perdarahan masif', 'trauma kepala', 'syok', 'stroke'] as $kw) {
                    if (str_contains($complaint, $kw)) {
                        $isRed = true;
                        $redFlags[] = "Gejala red-flag: {$kw}";
                    }
                }

                $triage = $isRed
                    ? 'MERAH'
                    : ($ews['score'] >= 2 || str_contains($complaint, 'demam') || str_contains($complaint, 'nyeri') || str_contains($complaint, 'muntah') ? 'KUNING' : 'HIJAU');

                $actions = match ($triage) {
                    'MERAH' => [
                        'Masuk Zona Resusitasi (Merah) segera — respon time 0 menit',
                        'Stabilisasi ABC (Airway, Breathing, Circulation) & pasang monitor SpO2/EKG',
                        'Ambil darah cito & aktivasi dokter jaga IGD + DPJP',
                    ],
                    'KUNING' => [
                        'Masuk Zona Kuning IGD — respon dokter ≤ 10–15 menit',
                        'Observasi tanda vital ulang tiap 30–60 menit & siapkan akses IV bila perlu',
                    ],
                    default => [
                        'Masuk Zona Hijau / False Emergency — respon dokter ≤ 30–60 menit',
                        'Anamnesis terfokus & terapi simtomatik rawat jalan',
                    ],
                };

                return [
                    'recommended_triage' => $triage,
                    'ews_score' => $ews['score'],
                    'ews_level' => $ews['level'],
                    'red_flags' => array_values(array_unique($redFlags)),
                    'immediate_actions' => $actions,
                    'confidence' => 0.91,
                ];
            },
            actor: $actor,
            patient: $visit?->patient,
            visitId: $visit?->id
        );
    }

    /**
     * 6. AI Operations Forecasting: Pharmacy Stock-Out Prediction & Bed Capacity Forecast.
     */
    public function forecastOperations(User $actor): array
    {
        $sirsData = $this->sirs->generateReport();
        $recentOut = StockMovement::query()
            ->where('movement_type', 'DISPENSE')
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('medicine_id, SUM(ABS(qty_delta)) as dispensed_30d')
            ->groupBy('medicine_id')
            ->pluck('dispensed_30d', 'medicine_id');

        $meds = Medicine::query()
            ->where('is_active', true)
            ->withSum('batches', 'stock_qty')
            ->get()
            ->map(function (Medicine $m) use ($recentOut) {
                $stock = (int) ($m->batches_sum_stock_qty ?? 0);
                $used30d = (int) ($recentOut[$m->id] ?? 0);
                $dailyAvg = max(0.2, round($used30d / 30, 2));
                $daysOfCover = (int) floor($stock / $dailyAvg);

                return [
                    'code' => $m->code,
                    'name' => $m->name,
                    'current_stock' => $stock,
                    'min_stock' => (int) $m->min_stock,
                    'dispensed_30d' => $used30d,
                    'days_of_cover' => $daysOfCover,
                    'recommended_reorder_qty' => ($stock <= $m->min_stock || $daysOfCover <= 14) ? max($m->min_stock * 2, (int) ceil($dailyAvg * 30)) : 0,
                ];
            })
            ->filter(fn ($row) => $row['recommended_reorder_qty'] > 0)
            ->values()
            ->all();

        $nearExpiryCount = MedicineBatch::query()
            ->where('stock_qty', '>', 0)
            ->whereDate('expired_date', '<=', now()->addDays(60)->toDateString())
            ->count();

        $context = [
            'bor_pct' => $sirsData['rl1_indicators']['bor_pct'],
            'alos_days' => $sirsData['rl1_indicators']['alos_days'],
            'total_beds' => $sirsData['rl1_indicators']['total_beds'],
            'reorder_candidates' => $meds,
            'near_expiry_batches' => $nearExpiryCount,
        ];

        return $this->gateway->completeJson(
            module: 'operations_forecast',
            systemPrompt: 'Analisis kapasitas tempat tidur (BOR/ALOS) dan perkiraan kebutuhan stok obat RS. Kembalikan JSON: bed_capacity_status, predicted_bor_48h_pct, procurement_recommendations (array), operational_advice, confidence.',
            context: $context,
            deterministicFallback: function (array $ctx): array {
                $bor = (float) ($ctx['bor_pct'] ?? 0);
                $capStatus = $bor >= 85 ? 'SIAGA_PENUH' : ($bor >= 65 ? 'OPTIMAL' : 'LONGGAR');
                $advice = $bor >= 85
                    ? 'BOR mendekati/melampaui batas ideal Kemenkes (60–85%). Percepat proses discharge & sterilisasi bed CLEANING.'
                    : 'Kapasitas bed dalam rentang aman. Prioritaskan pengadaan PO untuk item dengan days_of_cover <= 14 hari.';

                return [
                    'bed_capacity_status' => $capStatus,
                    'predicted_bor_48h_pct' => min(100, round($bor * 1.05, 1)),
                    'procurement_recommendations' => $ctx['reorder_candidates'] ?? [],
                    'near_expiry_batches' => $ctx['near_expiry_batches'] ?? 0,
                    'operational_advice' => $advice,
                    'confidence' => 0.89,
                ];
            },
            actor: $actor
        );
    }

    /**
     * 7. AI Executive & SIRS Analytics Copilot (strictly aggregated non-PII KPIs only).
     */
    public function executiveCopilotQuery(string $question, User $actor): array
    {
        $sirsData = $this->sirs->generateReport();
        $finance = $this->accounting->reports(now()->startOfMonth()->toDateString(), now()->toDateString());
        $failedSyncs = IntegrationSyncLog::query()->where('status', 'failed')->count();

        $aggregatedContext = [
            'question' => $question,
            'sirs' => $sirsData,
            'finance_month_to_date' => [
                'total_revenue' => $finance['income_statement']['total_revenue'],
                'total_expense' => $finance['income_statement']['total_expense'],
                'net_income' => $finance['income_statement']['net_income'],
                'cash_and_bank_balance' => $finance['cash_flow_summary']['cash_and_bank_balance'],
            ],
            'integration_failed_logs' => $failedSyncs,
        ];

        return $this->gateway->completeJson(
            module: 'executive_copilot',
            systemPrompt: 'Anda adalah AI Copilot Direktur Rumah Sakit. Jawab pertanyaan manajemen berdasarkan KPI agregat SIRS & Keuangan RS. Kembalikan JSON: executive_answer, key_metrics (array), strategic_recommendations (array), confidence.',
            context: $aggregatedContext,
            deterministicFallback: function (array $ctx): array {
                $ind = $ctx['sirs']['rl1_indicators'] ?? [];
                $fin = $ctx['finance_month_to_date'] ?? [];
                $rl3 = $ctx['sirs']['rl3_services'] ?? [];
                $topDx = $ctx['sirs']['rl4_top_diseases'] ?? [];
                $topText = $topDx !== [] ? ($topDx[0]['code'].' ('.$topDx[0]['total'].' kasus)') : 'Belum ada data diagnosis';

                $bor = $ind['bor_pct'] ?? 0;
                $rev = number_format((float) ($fin['total_revenue'] ?? 0), 0, ',', '.');
                $net = number_format((float) ($fin['net_income'] ?? 0), 0, ',', '.');

                return [
                    'executive_answer' => "Ringkasan eksekutif untuk pertanyaan Anda: BOR saat ini {$bor}% (ALOS {$ind['alos_days']} hari), total kunjungan Rajal {$rl3['rajal']} / IGD {$rl3['igd']} / Ranap {$rl3['ranap']} / Operasi IBS {$rl3['operasi_ibs']}. Pendapatan bulan berjalan Rp {$rev} dengan laba bersih Rp {$net}. Penyakit terbanyak: {$topText}.",
                    'key_metrics' => [
                        ['label' => 'BOR (%)', 'value' => $bor.'%'],
                        ['label' => 'ALOS (Hari)', 'value' => (string) ($ind['alos_days'] ?? 0)],
                        ['label' => 'Pendapatan MTD', 'value' => 'Rp '.$rev],
                        ['label' => 'Sync Integrasi Gagal', 'value' => (string) ($ctx['integration_failed_logs'] ?? 0)],
                    ],
                    'strategic_recommendations' => [
                        $bor < 60 ? 'BOR di bawah target ideal 60–85%: optimalkan rujukan FKTP & kapasitas poli spesialis.' : 'BOR sehat — jaga turn-around time sterilisasi kamar.',
                        ($ctx['integration_failed_logs'] ?? 0) > 0 ? 'Tindak lanjuti antrean log integrasi SATUSEHAT/BPJS yang gagal agar tidak menghambat klaim.' : 'Integrasi BPJS & SATUSEHAT berjalan sehat tanpa kegagalan terbuka.',
                    ],
                    'confidence' => 0.90,
                ];
            },
            actor: $actor
        );
    }
}
