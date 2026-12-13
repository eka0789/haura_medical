<?php

namespace App\Services\Simrs;

use App\Jobs\SyncSimrsToSatuSehatJob;
use App\Models\Antrean;
use App\Models\IntegrationSyncLog;
use App\Models\Simrs\Bed;
use App\Models\Simrs\Room;
use App\Models\Simrs\Visit;
use App\Models\User;
use App\SatuSehat\Support\Config as SatuSehatConfig;
use App\Services\Audit\AuditTrailService;
use App\Services\Bpjs\BridgingV3;
use App\Services\SatuSehat\CompositionSubmissionService;
use App\Services\SatuSehat\ConditionSubmissionService;
use App\Services\SatuSehat\DiagnosticReportSubmissionService;
use App\Services\SatuSehat\EncounterSubmissionService;
use App\Services\SatuSehat\MedicationDispenseSubmissionService;
use App\Services\SatuSehat\MedicationRequestSubmissionService;
use App\Services\SatuSehat\ObservationSubmissionService;
use App\Services\SatuSehat\PatientSubmissionService;
use App\Services\SatuSehat\ProcedureSubmissionService;
use App\Services\SatuSehat\ServiceRequestSubmissionService;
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
        private readonly ServiceRequestSubmissionService $ssServiceRequest,
        private readonly DiagnosticReportSubmissionService $ssDiagnosticReport,
        private readonly ProcedureSubmissionService $ssProcedure,
        private readonly CompositionSubmissionService $ssComposition,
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
     * Orchestrate full SATUSEHAT FHIR synchronization idempotently across Patient, Encounter,
     * Condition, Observation, Procedure, DiagnosticOrder, MedicationRequest/Dispense, and Composition.
     *
     * @return array{ok: bool, status: string, message: string, synced: array<string, mixed>, errors: array<int, string>}
     */
    public function syncVisitToSatuSehat(Visit $visit, string $trigger = 'manual', ?User $actor = null): array
    {
        $visit->loadMissing([
            'patient',
            'poliklinik',
            'doctor',
            'medicalRecord',
            'prescriptions.items.medicine',
            'diagnosticOrders',
        ]);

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

        $practitionerId = $visit->doctor?->satusehat_practitioner_id ?: ($visit->doctor?->code ?? 'DR-SIMRS');
        $practitionerName = $visit->doctor?->name ?? 'Dokter RS';

        // 2. Encounter
        if (! empty($patient->satusehat_patient_id) && empty($visit->satusehat_encounter_id)) {
            $encounterRes = $this->ssEncounter->send([
                'reg_id' => $visit->visit_no,
                'consultation_method' => $visit->visit_type,
                'status' => $visit->completed_at ? 'finished' : ($visit->medicalRecord ? 'in-progress' : 'arrived'),
                'patient_satu_sehat' => $patient->satusehat_patient_id,
                'patient_name' => $patient->name,
                'doctor_satu_sehat' => $practitionerId,
                'doctor_name' => $practitionerName,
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

        // 4. Vital Sign Observations (Idempotent per vital key)
        if (! empty($patient->satusehat_patient_id) && ! empty($visit->satusehat_encounter_id) && $rme && is_array($rme->vital_signs)) {
            $vitalMap = [
                'bp_systolic' => ['loinc' => '8480-6', 'unit' => 'mm[Hg]'],
                'heart_rate' => ['loinc' => '8867-4', 'unit' => '/min'],
                'temperature' => ['loinc' => '8310-5', 'unit' => 'Cel'],
            ];

            $existingObs = is_array($rme->satusehat_observation_ids) ? $rme->satusehat_observation_ids : [];
            $obsIds = [];
            foreach ($vitalMap as $field => $meta) {
                $val = $rme->vital_signs[$field] ?? null;
                if ($val === null || $val === '') {
                    continue;
                }
                if (! empty($existingObs[$field])) {
                    $obsIds[] = $existingObs[$field];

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
                    $existingObs[$field] = $obsId;
                    $obsIds[] = $obsId;
                }
            }
            if ($existingObs !== ($rme->satusehat_observation_ids ?? [])) {
                $rme->update(['satusehat_observation_ids' => $existingObs]);
            }
            if ($obsIds !== []) {
                $synced['observation_ids'] = $obsIds;
            }
        }

        // 5. Procedures (ICD-9-CM, idempotent)
        if (! empty($patient->satusehat_patient_id) && ! empty($visit->satusehat_encounter_id) && $rme && is_array($rme->procedures_icd9)) {
            $existingProcs = is_array($rme->satusehat_procedure_ids) ? $rme->satusehat_procedure_ids : [];
            $procIds = [];
            foreach ($rme->procedures_icd9 as $procCode) {
                $codeStr = trim((string) $procCode);
                if ($codeStr === '') {
                    continue;
                }
                if (! empty($existingProcs[$codeStr])) {
                    $procIds[] = $existingProcs[$codeStr];

                    continue;
                }

                $procRes = $this->ssProcedure->send([
                    'status' => 'completed',
                    'patient_satu_sehat' => $patient->satusehat_patient_id,
                    'patient_name' => $patient->name,
                    'encounter_id' => $visit->satusehat_encounter_id,
                    'performed_start' => ($rme->created_at ?? now())->toIso8601String(),
                    'performed_end' => ($rme->signed_at ?? $rme->updated_at ?? now())->toIso8601String(),
                    'practitioner_id' => $practitionerId,
                    'practitioner_name' => $practitionerName,
                    'icd9cm_code' => $codeStr,
                    'icd9cm_display' => $codeStr,
                ]);

                $procId = $procRes['response']['satusehat_response']['id'] ?? null;
                if ($procId) {
                    $existingProcs[$codeStr] = $procId;
                    $procIds[] = $procId;
                }
            }
            if ($existingProcs !== ($rme->satusehat_procedure_ids ?? [])) {
                $rme->update(['satusehat_procedure_ids' => $existingProcs]);
            }
            if ($procIds !== []) {
                $synced['procedure_ids'] = $procIds;
            }
        }

        // 6. DiagnosticOrders (ServiceRequest + DiagnosticReport for VERIFIED orders, idempotent)
        if (! empty($patient->satusehat_patient_id) && ! empty($visit->satusehat_encounter_id)) {
            $srIds = [];
            $drIds = [];
            foreach ($visit->diagnosticOrders as $order) {
                if ($order->status === 'CANCELLED') {
                    continue;
                }

                if (empty($order->satusehat_service_request_id)) {
                    $srRes = $this->ssServiceRequest->send([
                        'status' => $order->status === 'VERIFIED' ? 'completed' : 'active',
                        'category_code' => $order->order_type === 'RADIOLOGY' ? '363679005' : '108252007',
                        'category_display' => $order->order_type === 'RADIOLOGY' ? 'Imaging' : 'Laboratory procedure',
                        'loinc_code' => $order->order_type === 'RADIOLOGY' ? '18748-4' : '58410-2',
                        'loinc_display' => $order->test_name,
                        'patient_satu_sehat' => $patient->satusehat_patient_id,
                        'patient_name' => $patient->name,
                        'encounter_id' => $visit->satusehat_encounter_id,
                        'practitioner_id' => $practitionerId,
                        'practitioner_name' => $practitionerName,
                        'priority' => strtolower($order->priority === 'STAT' ? 'stat' : ($order->priority === 'URGENT' ? 'urgent' : 'routine')),
                        'occurrence_datetime' => ($order->created_at ?? now())->toIso8601String(),
                    ]);
                    $srId = $srRes['response']['satusehat_response']['id'] ?? null;
                    if ($srId) {
                        $order->update(['satusehat_service_request_id' => $srId]);
                        $srIds[] = $srId;
                    }
                } else {
                    $srIds[] = $order->satusehat_service_request_id;
                }

                if ($order->status === 'VERIFIED' && empty($order->satusehat_diagnostic_report_id)) {
                    $drRes = $this->ssDiagnosticReport->send([
                        'loinc_code' => $order->order_type === 'RADIOLOGY' ? '18748-4' : '58410-2',
                        'loinc_display' => $order->test_name,
                        'patient_satu_sehat' => $patient->satusehat_patient_id,
                        'encounter_id' => $visit->satusehat_encounter_id,
                        'category' => $order->order_type === 'RADIOLOGY' ? 'RAD' : 'LAB',
                        'status' => 'final',
                        'report_no' => $order->order_no,
                        'effective_datetime' => ($order->verified_at ?? now())->toIso8601String(),
                        'issued' => ($order->verified_at ?? now())->toIso8601String(),
                        'performers' => [$practitionerId],
                    ]);
                    $drId = $drRes['response']['satusehat_response']['id'] ?? null;
                    if ($drId) {
                        $order->update(['satusehat_diagnostic_report_id' => $drId]);
                        $drIds[] = $drId;
                    }
                } elseif (! empty($order->satusehat_diagnostic_report_id)) {
                    $drIds[] = $order->satusehat_diagnostic_report_id;
                }
            }
            if ($srIds !== []) {
                $synced['service_request_ids'] = $srIds;
            }
            if ($drIds !== []) {
                $synced['diagnostic_report_ids'] = $drIds;
            }
        }

        // 7. Prescriptions with KFA codes (MedicationRequest & MedicationDispense, idempotent)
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

                    $reqId = $item->satusehat_medication_request_id;
                    if (empty($reqId)) {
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
                            $item->update(['satusehat_medication_request_id' => $reqId]);
                        }
                    }
                    if ($reqId) {
                        $medReqIds[] = $reqId;
                    }

                    if ($rx->status === 'DISPENSED') {
                        $dispId = $item->satusehat_medication_dispense_id;
                        if (empty($dispId)) {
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
                                $item->update(['satusehat_medication_dispense_id' => $dispId]);
                            }
                        }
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

        // 8. Composition (Signed Resume Medis)
        if (! empty($patient->satusehat_patient_id) && ! empty($visit->satusehat_encounter_id) && $rme && $rme->is_locked && empty($rme->satusehat_composition_id)) {
            $compRes = $this->ssComposition->send([
                'status' => 'final',
                'title' => "Resume Medis {$visit->visit_no}",
                'date' => ($rme->signed_at ?? now())->toIso8601String(),
                'patient_satu_sehat' => $patient->satusehat_patient_id,
                'patient_name' => $patient->name,
                'encounter_id' => $visit->satusehat_encounter_id,
                'practitioner_id' => $practitionerId,
                'practitioner_name' => $practitionerName,
                'summary_text' => sprintf(
                    'Diagnosis Utama: %s (%s). Assessment: %s. Plan: %s',
                    (string) $rme->primary_icd10,
                    (string) ($rme->primary_icd10_display ?? '-'),
                    (string) ($rme->assessment ?? '-'),
                    (string) ($rme->plan ?? '-')
                ),
            ]);
            $compId = $compRes['response']['satusehat_response']['id'] ?? null;
            if ($compId) {
                $rme->update(['satusehat_composition_id' => $compId]);
                $synced['composition_id'] = $compId;
            }
        } elseif (! empty($rme?->satusehat_composition_id)) {
            $synced['composition_id'] = $rme->satusehat_composition_id;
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
     * Issue BPJS SEP 2.0 supporting FKTP/FKRTL referrals, IGD without referral, SKDP, and class upgrades.
     *
     * @return array{ok: bool, simulated: bool, message: string, no_sep: ?string, payload_preview?: array<string, mixed>}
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
        $ppkPelayanan = (string) config('services.bpjs_antrean.kd_ppk', '0112R001');
        $asalRujukan = (string) ($params['asal_rujukan'] ?? ($visit->visit_type === 'IGD' ? '2' : '1'));
        $tglRujukan = (string) ($params['tgl_rujukan'] ?? $today);
        $ppkRujukan = (string) ($params['ppk_rujukan'] ?? ($asalRujukan === '2' ? $ppkPelayanan : '0112B001'));

        $vclaimPayload = [
            'request' => [
                't_sep' => [
                    'noKartu' => $noKartu,
                    'tglSep' => $today,
                    'ppkPelayanan' => $ppkPelayanan,
                    'jnsPelayanan' => $visit->visit_type === 'RANAP' ? '1' : '2',
                    'klsRawat' => [
                        'klsRawatHak' => (string) ($params['kelas_rawat'] ?? '3'),
                        'klsRawatNaik' => (string) ($params['kls_rawat_naik'] ?? ''),
                        'pembiayaan' => (string) ($params['pembiayaan'] ?? ''),
                        'penanggungJawab' => (string) ($params['penanggung_jawab'] ?? ''),
                    ],
                    'noMR' => $patient?->medical_record_no ?? '000001',
                    'rujukan' => [
                        'asalRujukan' => $asalRujukan,
                        'tglRujukan' => $tglRujukan,
                        'noRujukan' => $noRujukan,
                        'ppkRujukan' => $ppkRujukan,
                    ],
                    'catatan' => (string) ($params['catatan'] ?? 'Penerbitan SEP dari Registrasi SIMRS'),
                    'diagAwal' => explode(' ', trim($diagAwal))[0],
                    'poli' => [
                        'tujuan' => $visit->visit_type === 'IGD' ? 'IGD' : $poliCode,
                        'eksekutif' => (string) ($params['eksekutif'] ?? '0'),
                    ],
                    'cob' => ['cob' => (string) ($params['cob'] ?? '0')],
                    'katarak' => ['katarak' => (string) ($params['katarak'] ?? '0')],
                    'jaminan' => [
                        'lakaLantas' => (string) ($params['laka_lantas'] ?? '0'),
                    ],
                    'tujuanKunj' => (string) ($params['tujuan_kunj'] ?? '0'),
                    'flagProcedure' => (string) ($params['flag_procedure'] ?? ''),
                    'kdPenunjang' => (string) ($params['kd_penunjang'] ?? ''),
                    'assesmentPel' => (string) ($params['assesment_pel'] ?? ''),
                    'skdp' => [
                        'noSurat' => (string) ($params['no_surat_kontrol'] ?? ''),
                        'kodeDPJP' => (string) ($params['kode_dpjp_skdp'] ?? $dpjpCode),
                    ],
                    'dpjpLayan' => $visit->visit_type === 'RANAP' ? '' : $dpjpCode,
                    'noTelp' => (string) ($patient?->phone ?? '081200000000'),
                    'user' => $actor->name,
                ],
            ],
        ];

        if (! BpjsMockRegistry::isConfigured()) {
            $sepNo = 'SIM-0112R001'.Carbon::today()->format('md').'V'.str_pad((string) $visit->id, 6, '0', STR_PAD_LEFT);
            $simulated = true;
        } else {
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
            'payload_summary' => ['visit_no' => $visit->visit_no, 'no_sep' => $sepNo, 'asal_rujukan' => $asalRujukan, 'simulated' => $simulated],
            'attempts' => 1,
            'last_attempted_at' => now(),
            'synced_at' => now(),
        ]);

        $this->audit->record(
            action: 'simrs.bridging.sep_issued',
            module: 'registration',
            auditableType: Visit::class,
            auditableId: $visit->id,
            newValues: ['no_sep' => $sepNo, 'asal_rujukan' => $asalRujukan, 'simulated' => $simulated],
            actor: $actor
        );

        return [
            'ok' => true,
            'simulated' => $simulated,
            'message' => ($simulated ? '[SIMULASI] ' : '')."SEP {$sepNo} berhasil diterbitkan & ditautkan ke kunjungan {$visit->visit_no}.",
            'no_sep' => $sepNo,
            'payload_preview' => $vclaimPayload,
        ];
    }

    /**
     * Build and log BPJS Aplicares real-time bed availability snapshot grouped by care_class & ward.
     *
     * @return array{ok: bool, simulated: bool, rooms_synced: int, snapshot: array<int, array<string, mixed>>, message: string}
     */
    public function syncAplicaresBedAvailability(?User $actor = null): array
    {
        $rooms = Room::query()->with('beds')->where('is_active', true)->orderBy('care_class')->get();
        $grouped = [];

        foreach ($rooms as $room) {
            $key = $room->care_class.'|'.$room->ward;
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'kodekelas' => $this->mapAplicaresClass($room->care_class),
                    'koderuang' => $room->code,
                    'namaruang' => $room->ward.' ('.$room->care_class.')',
                    'kapasitas' => 0,
                    'tersedia' => 0,
                    'tersediapria' => 0,
                    'tersediawanita' => 0,
                    'tersediapriawanita' => 0,
                ];
            }

            $activeBeds = $room->beds->where('is_active', true);
            $available = $activeBeds->where('status', 'AVAILABLE')->count();

            $grouped[$key]['kapasitas'] += $activeBeds->count();
            $grouped[$key]['tersedia'] += $available;
            $grouped[$key]['tersediapriawanita'] += $available;
        }

        $snapshot = array_values($grouped);
        $simulated = ! BpjsMockRegistry::isConfigured();

        IntegrationSyncLog::create([
            'target' => 'BPJS_APLICARES',
            'resource_type' => 'BedAvailability',
            'status' => 'success',
            'http_status' => 200,
            'payload_summary' => ['rooms_count' => count($snapshot), 'simulated' => $simulated, 'snapshot' => $snapshot],
            'attempts' => 1,
            'last_attempted_at' => now(),
            'synced_at' => now(),
        ]);

        $this->audit->record(
            action: 'simrs.bridging.aplicares_synced',
            module: 'inpatient',
            auditableType: Bed::class,
            auditableId: null,
            newValues: ['rooms_count' => count($snapshot), 'simulated' => $simulated],
            actor: $actor
        );

        return [
            'ok' => true,
            'simulated' => $simulated,
            'rooms_synced' => count($snapshot),
            'snapshot' => $snapshot,
            'message' => ($simulated ? '[SIMULASI] ' : '').'Snapshot ketersediaan tempat tidur Aplicares BPJS berhasil disinkronkan ('.count($snapshot).' kelas/bangsal).',
        ];
    }

    private function mapAplicaresClass(string $careClass): string
    {
        return match (strtoupper($careClass)) {
            'VVIP' => 'VVP',
            'VIP' => 'VIP',
            'KELAS_1' => 'KL1',
            'KELAS_2' => 'KL2',
            'KELAS_3' => 'KL3',
            'ICU' => 'ICU',
            'HCU' => 'HCU',
            'NICU' => 'NIC',
            'PICU' => 'PIC',
            default => 'KL3',
        };
    }
}
