<?php

namespace App\Services\SatuSehat;

use App\SatuSehat\Http\HttpException;
use App\SatuSehat\SatuSehatManager;
use Throwable;

class PatientSubmissionService
{
    public function __construct(private readonly SatuSehatManager $ss) {}

    public function send(array $payload): array
    {
        try {
            $builder = $this->ss->patient()
                ->setNik((string) $payload['nik'])
                ->setName((string) $payload['name'])
                ->setGender((string) ($payload['gender'] ?? 'male'))
                ->setBirthDate((string) $payload['birth_date'])
                ->setMaritalStatus((string) ($payload['marital_status'] ?? 'S'));

            if (! empty($payload['phone'])) {
                $builder->setPhone((string) $payload['phone']);
            }
            if (! empty($payload['address_line'])) {
                $builder->setAddress(
                    (string) $payload['address_line'],
                    $payload['city'] ?? null,
                    $payload['postal_code'] ?? null
                );
            }

            $fhirPayload = $builder->toArray();
            $response = $this->ss->fhir()->post('Patient', $fhirPayload);

            return [
                'ok' => true,
                'code' => 201,
                'message' => 'Berhasil kirim Patient ke SATUSEHAT',
                'response' => [
                    'satusehat_response' => $response,
                    'request_payload' => $fhirPayload,
                ],
            ];
        } catch (HttpException $e) {
            return [
                'ok' => false,
                'code' => $e->getStatusCode(),
                'message' => 'Gagal kirim Patient ke SATUSEHAT',
                'response' => json_decode($e->getBody(), true) ?? ['raw' => $e->getBody()],
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'code' => 502,
                'message' => 'Gagal kirim Patient ke SATUSEHAT: '.$e->getMessage(),
                'response' => ['error' => $e->getMessage()],
            ];
        }
    }

    public function lookupByNik(string $nik): array
    {
        try {
            $response = $this->ss->fhir()->get('Patient', [
                'identifier' => 'https://fhir.kemkes.go.id/id/nik|'.$nik,
            ]);

            return [
                'ok' => true,
                'code' => 200,
                'message' => 'Sukses cari Patient SATUSEHAT',
                'response' => $response,
            ];
        } catch (HttpException $e) {
            return [
                'ok' => false,
                'code' => $e->getStatusCode(),
                'message' => 'Gagal cari Patient SATUSEHAT',
                'response' => json_decode($e->getBody(), true) ?? ['raw' => $e->getBody()],
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'code' => 502,
                'message' => 'Gagal cari Patient SATUSEHAT: '.$e->getMessage(),
                'response' => ['error' => $e->getMessage()],
            ];
        }
    }
}
