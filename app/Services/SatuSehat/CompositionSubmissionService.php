<?php

namespace App\Services\SatuSehat;

use App\SatuSehat\Http\HttpException;
use App\SatuSehat\SatuSehatManager;
use App\SatuSehat\Support\DateHelper;
use Throwable;

class CompositionSubmissionService
{
    public function __construct(private readonly SatuSehatManager $ss) {}

    public function send(array $payload): array
    {
        try {
            $builder = $this->ss->composition()
                ->setStatus((string) ($payload['status'] ?? 'final'))
                ->setTitle((string) ($payload['title'] ?? 'Resume Medis'))
                ->setDate(DateHelper::safeDateTime($payload['date'] ?? null) ?? now()->toIso8601String())
                ->setSubject((string) $payload['patient_satu_sehat'], (string) ($payload['patient_name'] ?? ''))
                ->setEncounter((string) $payload['encounter_id'])
                ->setAuthor((string) $payload['practitioner_id'], (string) ($payload['practitioner_name'] ?? ''));

            foreach ($payload['sections'] ?? [] as $section) {
                $builder->addSection(
                    (string) ($section['loinc_code'] ?? '10164-2'),
                    (string) ($section['loinc_display'] ?? 'History of Present Illness'),
                    (string) ($section['title'] ?? 'Ringkasan Klinis'),
                    (string) ($section['narrative'] ?? '')
                );
            }

            if (empty($payload['sections'])) {
                $builder->addSection('29545-1', 'Physical findings', 'Resume Klinis', (string) ($payload['summary_text'] ?? 'Kondisi stabil saat pulang'));
            }

            $fhirPayload = $builder->toArray();
            $response = $this->ss->fhir()->post('Composition', $fhirPayload);

            return [
                'ok' => true,
                'code' => 201,
                'message' => 'Berhasil kirim Composition ke SATUSEHAT',
                'response' => [
                    'satusehat_response' => $response,
                    'request_payload' => $fhirPayload,
                ],
            ];
        } catch (HttpException $e) {
            return [
                'ok' => false,
                'code' => $e->getStatusCode(),
                'message' => 'Gagal kirim Composition ke SATUSEHAT',
                'response' => json_decode($e->getBody(), true) ?? ['raw' => $e->getBody()],
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'code' => 502,
                'message' => 'Gagal kirim Composition ke SATUSEHAT: '.$e->getMessage(),
                'response' => ['error' => $e->getMessage()],
            ];
        }
    }
}
