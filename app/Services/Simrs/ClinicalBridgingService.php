<?php

namespace App\Services\Simrs;

use App\Jobs\SyncSimrsToSatuSehatJob;
use App\Models\Antrean;
use App\Models\IntegrationSyncLog;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\SatuSehat\Support\Config as SatuSehatConfig;
use App\Services\Audit\AuditTrailService;
use App\Services\Bpjs\BridgingV3;
use App\Services\SatuSehat\ConditionSubmissionService;
use App\Services\SatuSehat\EncounterSubmissionService;
use App\Services\SatuSehat\MedicationDispenseSubmissionService;
use App\Services\SatuSehat\MedicationRequestSubmissionService;
use App\Services\SatuSehat\ObservationSubmissionService;
use App\Services\SatuSehat\PatientSubmissionService;
use App\Support\Bpjs\BpjsMockRegistry;
use App\Support\Security\PiiRedactor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class ClinicalBridgingService
{
    public function __construct(
        private readonly SatuSehatConfig $ssConfig,
        private readonly PatientSubmissionService $ssPatient,
        private readonly EncounterSubmissionService $ssEncounter,
        private readonly ConditionSubmissionService $ssCondition,
        private readonly ObservationSubmissionService $ssObservation,
        private readonly MedicationRequestSubmissionService $ssMedReq,
        private readonly MedicationDispenseSubmissionService $ssMedDisp,
        private readonly BridgingV3 $vclaim,
        private readonly AuditTrailService $audit,
    ) {}

    public function isSatuSehatConfigured(): bool
    {
        try {
            $this->ssConfig->credentials();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Dispatch queued SATUSEHAT FHIR synchronization without risking local clinical transactions.
     */
    public function dispatchSatuSehatSync(Visit $visit, string $trigger = 'auto', ?User $actor = null, bool $force = false): bool
    {
        if (! $force && ! config('satusehat.auto_sync', false)) {
            return false;
        }

        if (! $this->isSatuSehatConfigured()) {
            return false;
        }

        try {
            SyncSimrsToSatuSehatJob::dispatch($visit->id, $trigger);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Orchestrate Patient -> Encounter -> Condition -> Observation -> MedicationRequest/Dispense FHIR sync.
     *
     * @return array{ok: bool, status: string, message: string, synced: array<string, mixed>, errors: array<int, string>}
     */
    public function syncVisitToSatuSehat(Visit $visit, string $trigger = 'manual', ?User $actor = null): array
    {
        $visit->loadMissing(['patient', 'poliklinik', 'doctor', 'medicalRecord', 'prescriptions.items.medicine']);

        if (! $this->isSatuSehatConfigured()) {
            return [
                'ok' => false,
                'status' => 'skipped_unconfigured',
                'message' => 'Kredensial SATUSEHAT belum dikonfigurasi pada server (.env). Sinkronisasi otomatis dilewati tanpa mengganggu layanan lokal.',
                'synced' => [],
                'errors' => ['Kredensial SATUSEHAT belum diisi.'],
            ];
        }

        $synced = [];
        $errors = [];
        $patient = $visit->patient;

        if (! $patient) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Data pasien tidak ditemukan pada kunjungan.',
                'synced' => [],
                'errors' => ['Patient missing'],
            ];
        }

        // 1. Patient IHS lookup/registration (skip if unidentified IGD patient without NIK)
        if (empty($patient->satusehat_patient_id) && ! empty($patient->nik)) {
            $lookup = $this->ssPatient->lookupByNik((string) $patient->nik);
            $ihsId = $lookup['response']['entry'][0]['resource']['id'] ?? null;

            if (! $ihsId) {
                $created = $this->ssPatient->send([
                    'nik' => (string) $patient->nik,
                    'name' => $patient->name,
                    'gender' => in_array($patient->gender, ['male', 'female'], true) ? $patient->gender : 'male',
                    'birth_date' => $patient->birth_date?->toDateString() ?? '1990-01-01',
                    'phone' => $patient->phone,
                    'address_line' => $patient->address,
                ]);
                $ihsId = $created['response']['satusehat_response']['id'] ?? null;
                if (! $ihsId && empty($created['ok'])) {
                    $errors[] = 'Patient: '.($created['message'] ?? 'Gagal sinkronisasi Patient');
                }
            }

            if ($ihsId) {
                $patient->update(['satusehat_patient_id' => $ihsId]);
                $synced['patient_id'] = $ihsId;
            }
        } elseif (! empty($patient->satusehat_patient_id)) {
            $synced['patient_id'] = $patient->satusehat_patient_id;
        }

        // 2. Encounter
        if (! empty($patient->satusehat_patient_id) && empty($visit->satusehat_encounter_id)) {
            $encounterRes = $this->ssEncounter->send([
                'reg_id' => $visit->visit_no,
                'consultation_method' => $visit->visit_type,
                'status' => $visit->completed_at ? 'finished' : ($visit->medicalRecord ? 'in-progress' : 'arrived'),
                'patient_satu_sehat' => $patient->satusehat_patient_id,
                'patient_name' => $patient->name,
                'doctor_satu_sehat' => $visit->doctor?->satusehat_practitioner_id ?: ($visit->doctor?->code ?? 'DR-SIMRS'),
                'doctor_name' => $visit->doctor?->name ?? 'Dokter RS',
                'location_id' => $visit->poliklinik?->satusehat_location_id ?: ($visit->poliklinik?->code ?? 'LOC-SIMRS'),
                'location_name' => $visit->poliklinik?->name ?? 'Unit Pelayanan RS',
                'arrived' => ($visit->registered_at ?? now())->toIso8601String(),
                'inprogress' => $visit->medicalRecord ? $visit->medicalRecord->created_at?->toIso8601String() : null,
                'finished' => $visit->completed_at?->toIso8601String(),
            ]);

            $encId = $encounterRes['response']['satusehat_response']['id'] ?? null;
            if ($encId) {
                $visit->update(['satusehat_encounter_id' => $encId]);
                $synced['encounter_id'] = $encId;
            } else {
                $errors[] = 'Encounter: '.($encounterRes['message'] ?? 'Gagal kirim Encounter');
            }
        } elseif (! empty($visit->satusehat_encounter_id)) {
            $synced['encounter_id'] = $visit->satusehat_encounter_id;
        }

        // 3. Condition (Primary ICD-10)
        $rme = $visit->medicalRecord;
        if (! empty($patient->satusehat_patient_id) && ! empty($visit->satusehat_encounter_id) && $rme && ! empty($rme->primary_icd10) && empty($rme->satusehat_condition_id)) {
            $condRes = $this->ssCondition->send([
                'icd10_code' => $rme->primary_icd10,
                'icd10_display' => $rme->primary_icd10_display ?: $rme->primary_icd10,
                'patient_satu_sehat' => $patient->satusehat_patient_id,
                'patient_name' => $patient->name,
                'encounter_id' => $visit->satusehat_encounter_id,
                'onset_datetime' => ($rme->signed_at ?? $rme->updated_at ?? now())->toIso8601String(),
            ]);

            $condId = $condRes['response']['satusehat_response']['id'] ?? null;
            if ($condId) {
                $rme->update(['satusehat_condition_id' => $condId]);
                $synced['condition_id'] = $condId;
            } else {
                $errors[] = 'Condition: '.($condRes['message'] ?? 'Gagal kirim Condition');
            }
        } elseif (! empty($rme?->satusehat_condition_id)) {
            $synced['condition_id'] = $rme->satusehat_condition_id;
        }

        // 4. Vital Sign Observations
        if (! empty($patient->satusehat_patient_id) && ! empty($visit->satusehat_encounter_id) && $rme && is_array($rme->vital_signs)) {
            $vitalMap = [
                'bp_systolic' => ['loinc' => '8480-6', 'unit' => 'mm[Hg]'],
                'heart_rate' => ['loinc' => '8867-4', 'unit' => '/min'],
                'temperature' => ['loinc' => '8310-5', 'unit' => 'Cel'],
            ];

            $obsIds = [];
            foreach ($vitalMap as $field => $meta) {
                $val = $rme->vital_signs[$field] ?? null;
                if ($val === null || $val === '') {
                    continue;
                }
                $obsRes = $this->ssObservation->send([
                    'category' => 'vital-signs',
                    'loinc_code' => $meta['loinc'],
                    'patient_satu_sehat' => $patient->satusehat_patient_id,
                    'patient_name' => $patient->name,
                    'encounter_id' => $visit->satusehat_encounter_id,
                    'effective_datetime' => ($rme->updated_at ?? now())->toIso8601String(),
                    'value' => (float) $val,
                    'unit' => $meta['unit'],
                ]);
                $obsId = $obsRes['response']['satusehat_response']['id'] ?? null;
                if ($obsId) {
                    $obsIds[] = $obsId;
                }
            }
            if ($obsIds !== []) {
                $synced['observation_ids'] = $obsIds;
            }
        }

        // 5. Prescriptions with KFA codes (MedicationRequest & MedicationDispense)
        if (! empty($patient->satusehat_patient_id) && ! empty($visit->satusehat_encounter_id)) {
            $medReqIds = [];
            $medDispIds = [];
            foreach ($visit->prescriptions as $rx) {
                if ($rx->status === 'CANCELLED' || $rx->status === 'RETURNED') {
                    continue;
                }
                foreach ($rx->items as $item) {
                    $kfa = $item->medicine?->kfa_code;
                    if (empty($kfa)) {
                        continue;
                    }
                    $reqRes = $this->ssMedReq->send([
                        'kfa_code' => $kfa,
                        'kfa_display' => $item->medicine->name,
                        'prescription_no' => $rx->prescription_no,
                        'patient_satu_sehat' => $patient->satusehat_patient_id,
                        'encounter_id' => $visit->satusehat_encounter_id,
                        'authored_on' => ($rx->created_at ?? now())->toIso8601String(),
                        'dispense_quantity' => (int) $item->qty,
                        'dispense_unit' => $item->medicine->unit ?? 'TAB',
                    ]);
                    $reqId = $reqRes['response']['satusehat_response']['id'] ?? null;
                    if ($reqId) {
                        $medReqIds[] = $reqId;
                    }

                    if ($rx->status === 'DISPENSED') {
                        $dispRes = $this->ssMedDisp->send([
                            'kfa_code' => $kfa,
                            'kfa_display' => $item->medicine->name,
                            'dispensing_no' => $rx->prescription_no,
                            'patient_satu_sehat' => $patient->satusehat_patient_id,
                            'encounter_id' => $visit->satusehat_encounter_id,
                            'medication_request_id' => $reqId,
                            'quantity' => (float) ($item->dispensed_qty ?: $item->qty),
                            'quantity_unit' => $item->medicine->unit ?? 'TAB',
                            'when_handed_over' => ($rx->dispensed_at ?? now())->toIso8601String(),
                        ]);
                        $dispId = $dispRes['response']['satusehat_response']['id'] ?? null;
                        if ($dispId) {
                            $medDispIds[] = $dispId;
                        }
                    }
                }
            }
            if ($medReqIds !== []) {
                $synced['medication_request_ids'] = $medReqIds;
            }
            if ($medDispIds !== []) {
                $synced['medication_dispense_ids'] = $medDispIds;
            }
        }

        $ok = $errors === [];
        $status = $ok ? 'synced' : ($synced !== [] ? 'partial' : 'failed');

        $this->audit->record(
            action: 'simrs.bridging.satusehat_sync',
            module: 'integration',
            auditableType: Visit::class,
            auditableId: $visit->id,
            newValues: [
                'trigger' => $trigger,
                'status' => $status,
                'synced_keys' => array_keys($synced),
                'errors_count' => count($errors),
            ],
            actor: $actor
        );

        return [
            'ok' => $ok,
            'status' => $status,
            'message' => $ok
                ? "Sinkronisasi SATUSEHAT FHIR kunjungan {$visit->visit_no} berhasil."
                : 'Sinkronisasi SATUSEHAT selesai dengan catatan: '.implode('; ', $errors),
            'synced' => $synced,
            'errors' => $errors,
        ];
    }

    /**
     * Verify BPJS Kesehatan participant status directly from SIMRS registration/IGD.
     *
     * @return array{ok: bool, simulated: bool, message: string, peserta: mixed}
     */
    public function verifyBpjsParticipant(string $nomor, int $tipe = 1, ?User $actor = null): array
    {
        $clean = preg_replace('/\s+/', '', trim($nomor)) ?? '';
        if ($clean === '') {
            return ['ok' => false, 'simulated' => false, 'message' => 'Nomor BPJS / NIK wajib diisi.', 'peserta' => null];
        }

        if (! BpjsMockRegistry::isConfigured()) {
            return [
                'ok' => true,
                'simulated' => true,
                'message' => '[SIMULASI] Peserta JKN aktif terverifikasi (kredensial BPJS VClaim belum dikonfigurasi).',
                'peserta' => [
                    'noKartu' => $tipe === 1 ? $clean : '0001827364521',
                    'nik' => $tipe === 2 ? $clean : '3201120101900001',
                    'nama' => 'Peserta JKN Simulasi',
                    'statusPeserta' => ['kode' => '0', 'keterangan' => 'AKTIF'],
                    'hakKelas' => ['kode' => '1', 'keterangan' => 'KELAS I'],
                    'jenisPeserta' => ['keterangan' => 'PEKERJA PENERIMA UPAH (PPU)'],
                    'provUmum' => ['kdProvider' => '0112B001', 'nmProvider' => 'FKTP PUSKESMAS SIMULASI'],
                ],
            ];
        }

        try {
            $ok = $this->vclaim->queryGetPeserta($clean, $tipe)->exec();
            $res = $this->vclaim->getResponse();
            $peserta = is_object($res) ? ($res->peserta ?? $res) : $res;

            IntegrationSyncLog::create([
                'target' => 'BPJS_VCLAIM',
                'resource_type' => 'PesertaLookup',
                'status' => $ok ? 'success' : 'failed',
                'http_status' => $ok ? 200 : (int) ($this->vclaim->errorCode ?? 422),
                'payload_summary' => PiiRedactor::redact(['tipe' => $tipe, 'nomor' => $clean]),
                'error_message' => $ok ? null : ($this->vclaim->errorMessage ?? 'Peserta tidak ditemukan'),
                'attempts' => 1,
                'last_attempted_at' => now(),
                'synced_at' => $ok ? now() : null,
            ]);

            if (! $ok) {
                return [
                    'ok' => false,
                    'simulated' => false,
                    'message' => $this->vclaim->errorMessage ?? 'Peserta BPJS tidak ditemukan.',
                    'peserta' => null,
                ];
            }

            return [
                'ok' => true,
                'simulated' => false,
                'message' => 'Peserta BPJS Kesehatan terverifikasi melalui VClaim.',
                'peserta' => $peserta,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'simulated' => false,
                'message' => 'Koneksi VClaim gagal: '.$e->getMessage(),
                'peserta' => null,
            ];
        }
    }

    /**
     * Issue BPJS SEP 2.0 directly for a SIMRS Visit without corrupting local registration if VClaim fails.
     *
     * @return array{ok: bool, simulated: bool, message: string, no_sep: ?string}
     */
    public function issueSepForVisit(Visit $visit, array $params, User $actor): array
    {
        $visit->loadMissing(['patient', 'poliklinik', 'doctor']);
        $patient = $visit->patient;
        $noKartu = trim((string) ($params['no_kartu'] ?? $patient?->bpjs_no ?? ''));

        if ($noKartu === '') {
            return [
                'ok' => false,
                'simulated' => false,
                'message' => 'Nomor kartu BPJS pasien wajib diisi sebelum menerbitkan SEP.',
                'no_sep' => null,
            ];
        }

        $today = Carbon::today()->toDateString();
        $poliCode = (string) ($params['kode_poli'] ?? $visit->poliklinik?->bpjs_code ?? $visit->poliklinik?->code ?? 'INT');
        $dpjpCode = (string) ($params['kode_dpjp'] ?? $visit->doctor?->bpjs_dpjp_code ?? $visit->doctor?->code ?? '101');
        $diagAwal = (string) ($params['diag_awal'] ?? 'Z00.0');
        $noRujukan = (string) ($params['no_rujukan'] ?? '0');

        if (! BpjsMockRegistry::isConfigured()) {
            $sepNo = 'SIM-0112R001'.Carbon::today()->format('md').'V'.str_pad((string) $visit->id, 6, '0', STR_PAD_LEFT);
            $simulated = true;
        } else {
            $vclaimPayload = [
                'request' => [
                    't_sep' => [
                        'noKartu' => $noKartu,
                        'tglSep' => $today,
                        'ppkPelayanan' => (string) config('services.bpjs_antrean.kd_ppk', '0112R001'),
                        'jnsPelayanan' => $visit->visit_type === 'RANAP' ? '1' : '2',
                        'klsRawat' => ['klsRawatHak' => (string) ($params['kelas_rawat'] ?? '3')],
                        'noMR' => $patient?->medical_record_no ?? '000001',
                        'rujukan' => [
                            'asalRujukan' => '1',
                            'tglRujukan' => $today,
                            'noRujukan' => $noRujukan,
                            'ppkRujukan' => (string) config('services.bpjs_antrean.kd_ppk', '0112R001'),
                        ],
                        'catatan' => (string) ($params['catatan'] ?? 'Penerbitan SEP dari Registrasi SIMRS'),
                        'diagAwal' => explode(' ', trim($diagAwal))[0],
                        'poli' => ['tujuan' => $poliCode, 'eksekutif' => '0'],
                        'dpjpLayan' => $dpjpCode,
                        'user' => $actor->name,
                    ],
                ],
            ];

            if (! $this->vclaim->queryInsertSEP($vclaimPayload)->exec()) {
                IntegrationSyncLog::create([
                    'target' => 'BPJS_VCLAIM',
                    'resource_type' => 'SEP',
                    'local_reference_type' => Visit::class,
                    'local_reference_id' => $visit->id,
                    'status' => 'failed',
                    'http_status' => (int) ($this->vclaim->errorCode ?? 422),
                    'payload_summary' => PiiRedactor::redact($vclaimPayload),
                    'error_message' => $this->vclaim->errorMessage ?? 'Gagal menerbitkan SEP',
                    'attempts' => 1,
                    'last_attempted_at' => now(),
                ]);

                return [
                    'ok' => false,
                    'simulated' => false,
                    'message' => $this->vclaim->errorMessage ?? 'Gagal menerbitkan SEP ke BPJS VClaim.',
                    'no_sep' => null,
                ];
            }

            $res = $this->vclaim->getResponse();
            $sepNo = is_object($res) ? ($res->sep->noSep ?? $res->noSep ?? null) : null;
            if (! $sepNo) {
                return [
                    'ok' => false,
                    'simulated' => false,
                    'message' => 'Respons BPJS VClaim tidak menyertakan nomor SEP.',
                    'no_sep' => null,
                ];
            }
            $simulated = false;
        }

        DB::transaction(function () use ($visit, $sepNo) {
            $lockedVisit = Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $lockedVisit->update(['no_sep' => $sepNo]);

            Antrean::query()
                ->where('kode_booking', $lockedVisit->visit_no)
                ->update(['nomor_sep' => $sepNo]);
        });

        IntegrationSyncLog::create([
            'target' => 'BPJS_VCLAIM',
            'resource_type' => 'SEP',
            'local_reference_type' => Visit::class,
            'local_reference_id' => $visit->id,
            'external_id' => $sepNo,
            'status' => 'success',
            'http_status' => 200,
            'payload_summary' => ['visit_no' => $visit->visit_no, 'no_sep' => $sepNo, 'simulated' => $simulated],
            'attempts' => 1,
            'last_attempted_at' => now(),
            'synced_at' => now(),
        ]);

        $this->audit->record(
            action: 'simrs.bridging.sep_issued',
            module: 'registration',
            auditableType: Visit::class,
            auditableId: $visit->id,
            newValues: ['no_sep' => $sepNo, 'simulated' => $simulated],
            actor: $actor
        );

        return [
            'ok' => true,
            'simulated' => $simulated,
            'message' => ($simulated ? '[SIMULASI] ' : '')."SEP {$sepNo} berhasil diterbitkan & ditautkan ke kunjungan {$visit->visit_no}.",
            'no_sep' => $sepNo,
        ];
    }
}
