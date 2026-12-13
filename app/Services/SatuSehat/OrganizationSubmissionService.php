<?php

namespace App\Services\SatuSehat;

use App\SatuSehat\Http\HttpException;
use App\SatuSehat\SatuSehatManager;
use Throwable;

class OrganizationSubmissionService
{
    public function __construct(private readonly SatuSehatManager $ss) {}

    public function send(array $payload): array
    {
        try {
            $fhirPayload = $this->ss->organization()
                ->setIdentifier((string) $payload['identifier'])
                ->setName((string) $payload['name'])
                ->setType((string) ($payload['type_code'] ?? 'dept'), (string) ($payload['type_display'] ?? 'Hospital Department'))
                ->setPartOf($payload['part_of_org_id'] ?? null)
                ->setContact($payload['phone'] ?? null, $payload['email'] ?? null)
                ->toArray();

            $response = $this->ss->fhir()->post('Organization', $fhirPayload);

            return [
                'ok' => true,
                'code' => 201,
                'message' => 'Berhasil kirim Organization ke SATUSEHAT',
                'response' => [
                    'satusehat_response' => $response,
                    'request_payload' => $fhirPayload,
                ],
            ];
        } catch (HttpException $e) {
            return [
                'ok' => false,
                'code' => $e->getStatusCode(),
                'message' => 'Gagal kirim Organization ke SATUSEHAT',
                'response' => json_decode($e->getBody(), true) ?? ['raw' => $e->getBody()],
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'code' => 502,
                'message' => 'Gagal kirim Organization ke SATUSEHAT: '.$e->getMessage(),
                'response' => ['error' => $e->getMessage()],
            ];
        }
    }
}
