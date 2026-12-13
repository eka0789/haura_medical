<?php

namespace App\Services\SatuSehat;

use App\SatuSehat\Http\HttpException;
use App\SatuSehat\SatuSehatManager;
use App\SatuSehat\Support\DateHelper;
use Throwable;

class EncounterSubmissionService
{
    public function __construct(private readonly SatuSehatManager $ss) {}

    public function send(array $payload): array
    {
        try {
            $arrived = DateHelper::safeDateTime($payload['arrived'] ?? null) ?? ($payload['arrived'] ?? now()->toIso8601String());
            $inprogress = ! empty($payload['inprogress']) ? (DateHelper::safeDateTime($payload['inprogress']) ?? $payload['inprogress']) : null;
            $finished = ! empty($payload['finished']) ? (DateHelper::safeDateTime($payload['finished']) ?? $payload['finished']) : null;

            $status = $payload['status'] ?? ($finished ? 'finished' : ($inprogress ? 'in-progress' : 'arrived'));
            $doctorName = trim((string) ($payload['doctor_name'] ?? ''));

            $builder = $this->ss->encounter()
                ->setRegistrationId((string) $payload['reg_id'])
                ->setConsultationMethod((string) ($payload['consultation_method'] ?? 'RAJAL'))
                ->setStatus($status)
                ->setSubject((string) $payload['patient_satu_sehat'], (string) ($payload['patient_name'] ?? ''))
                ->setParticipant((string) $payload['doctor_satu_sehat'], $doctorName)
                ->setPeriod($arrived, $finished)
                ->addLocation(
                    (string) $payload['location_id'],
                    (string) ($payload['location_name'] ?? $payload['unit_name'] ?? ''),
                    $payload['service_class_code'] ?? null,
                    $payload['service_class_display'] ?? null,
                )
                ->addStatusHistory('arrived', $arrived, $inprogress ?? $finished);

            if ($inprogress) {
                $builder->addStatusHistory('in-progress', $inprogress, $finished);
            }
            if ($finished) {
                $builder->addStatusHistory('finished', $finished, $finished);
            }

            $fhirPayload = $builder->toArray();
            $response = $this->ss->fhir()->post('Encounter', $fhirPayload);

            return [
                'ok' => true,
                'code' => 200,
                'message' => 'Berhasil kirim Encounter ke SATUSEHAT',
                'response' => [
                    'satusehat_response' => $response,
                    'request_payload' => $fhirPayload,
                ],
            ];
        } catch (HttpException $e) {
            return [
                'ok' => false,
                'code' => $e->getStatusCode(),
                'message' => 'Gagal kirim Encounter ke SATUSEHAT',
                'response' => json_decode($e->getBody(), true) ?? ['raw' => $e->getBody()],
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'code' => 502,
                'message' => 'Gagal kirim Encounter ke SATUSEHAT: '.$e->getMessage(),
                'response' => ['error' => $e->getMessage()],
            ];
        }
    }
}
