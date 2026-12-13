<?php

namespace App\Services\SatuSehat;

use App\SatuSehat\Http\HttpException;
use App\SatuSehat\SatuSehatManager;
use Throwable;

class PractitionerSubmissionService
{
    public function __construct(private readonly SatuSehatManager $ss) {}

    public function send(array $payload): array
    {
        try {
            $builder = $this->ss->practitioner()
                ->setNik((string) $payload['nik'])
                ->setName((string) $payload['name'])
                ->setGender($payload['gender'] ?? null)
                ->setBirthDate($payload['birth_date'] ?? null)
                ->setStrNumber($payload['str_number'] ?? null);

            $fhirPayload = $builder->toArray();
            $response = $this->ss->fhir()->post('Practitioner', $fhirPayload);

            return [
                'ok' => true,
                'code' => 201,
                'message' => 'Berhasil kirim Practitioner ke SATUSEHAT',
                'response' => [
                    'satusehat_response' => $response,
                    'request_payload' => $fhirPayload,
                ],
            ];
        } catch (HttpException $e) {
            return [
                'ok' => false,
                'code' => $e->getStatusCode(),
                'message' => 'Gagal kirim Practitioner ke SATUSEHAT',
                'response' => json_decode($e->getBody(), true) ?? ['raw' => $e->getBody()],
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'code' => 502,
                'message' => 'Gagal kirim Practitioner ke SATUSEHAT: '.$e->getMessage(),
                'response' => ['error' => $e->getMessage()],
            ];
        }
    }
}
