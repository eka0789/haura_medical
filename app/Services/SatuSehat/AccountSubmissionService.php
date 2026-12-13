<?php

namespace App\Services\SatuSehat;

use App\SatuSehat\Http\HttpException;
use App\SatuSehat\SatuSehatManager;
use App\SatuSehat\Support\DateHelper;
use Throwable;

class AccountSubmissionService
{
    public function __construct(private readonly SatuSehatManager $ss) {}

    public function send(array $payload): array
    {
        try {
            $startDate = DateHelper::safeDateTime($payload['start_date']) ?? $payload['start_date'];
            $endDate = DateHelper::safeDateTime($payload['end_date']) ?? $payload['end_date'];

            $fhirPayload = $this->ss->account()
                ->setPatient($payload['patient_satu_sehat'], $payload['patient_name'])
                ->setServicePeriod($startDate, $endDate)
                ->setCoverage($payload['coverage_id'])
                ->toArray();

            $response = $this->ss->fhir()->post('Account', $fhirPayload);

            return [
                'ok' => true,
                'code' => 201,
                'message' => 'Berhasil kirim Account ke SATUSEHAT',
                'response' => [
                    'satusehat_response' => $response,
                    'request_payload' => $fhirPayload,
                ],
            ];
        } catch (HttpException $e) {
            return [
                'ok' => false,
                'code' => $e->getStatusCode(),
                'message' => 'Gagal kirim Account ke SATUSEHAT',
                'response' => json_decode($e->getBody(), true) ?? ['raw' => $e->getBody()],
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'code' => 502,
                'message' => 'Gagal kirim Account ke SATUSEHAT: '.$e->getMessage(),
                'response' => ['error' => $e->getMessage()],
            ];
        }
    }
}
