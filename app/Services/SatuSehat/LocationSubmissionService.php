<?php

namespace App\Services\SatuSehat;

use App\SatuSehat\Http\HttpException;
use App\SatuSehat\SatuSehatManager;
use Throwable;

class LocationSubmissionService
{
    public function __construct(private readonly SatuSehatManager $ss) {}

    public function send(array $payload): array
    {
        try {
            $fhirPayload = $this->ss->location()
                ->setIdentifier((string) $payload['identifier'])
                ->setName((string) $payload['name'])
                ->setDescription($payload['description'] ?? null)
                ->setPhysicalType((string) ($payload['physical_type_code'] ?? 'ro'), (string) ($payload['physical_type_display'] ?? 'Room'))
                ->setManagingOrganization($payload['managing_org_id'] ?? null)
                ->toArray();

            $response = $this->ss->fhir()->post('Location', $fhirPayload);

            return [
                'ok' => true,
                'code' => 201,
                'message' => 'Berhasil kirim Location ke SATUSEHAT',
                'response' => [
                    'satusehat_response' => $response,
                    'request_payload' => $fhirPayload,
                ],
            ];
        } catch (HttpException $e) {
            return [
                'ok' => false,
                'code' => $e->getStatusCode(),
                'message' => 'Gagal kirim Location ke SATUSEHAT',
                'response' => json_decode($e->getBody(), true) ?? ['raw' => $e->getBody()],
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'code' => 502,
                'message' => 'Gagal kirim Location ke SATUSEHAT: '.$e->getMessage(),
                'response' => ['error' => $e->getMessage()],
            ];
        }
    }
}
