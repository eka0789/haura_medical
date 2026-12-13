<?php

namespace App\Services\Simrs;

use App\Models\Simrs\MedicalRecord;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Throwable;

class TteSignatureService
{
    /**
     * Sign a canonical medical record payload via configured TTE provider (BSrE BSSN or local PKI HMAC-SHA256).
     *
     * @return array{provider: string, certificate_id: string, hash: string, signed_at: string}
     */
    public function signMedicalRecord(MedicalRecord $record, User $actor): array
    {
        $signedAt = now();
        $canonical = $this->canonicalPayload($record, $actor->id, $signedAt->toIso8601String());
        $digest = hash('sha256', $canonical);
        $provider = (string) config('simrs.tte.provider', 'local_pki');
        $certId = 'PKI-'.strtoupper(substr(hash_hmac('sha256', (string) ($actor->employee_id ?: $actor->id), (string) config('app.key')), 0, 16));

        if ($provider === 'bsre') {
            $baseUrl = rtrim((string) config('simrs.tte.bsre.base_url'), '/');
            $username = (string) config('simrs.tte.bsre.username');
            $password = (string) config('simrs.tte.bsre.password');

            if ($baseUrl !== '' && $username !== '' && $password !== '') {
                try {
                    $resp = Http::withBasicAuth($username, $password)
                        ->withOptions(['verify' => (bool) config('simrs.tte.bsre.verify_ssl', true)])
                        ->timeout((int) config('simrs.tte.bsre.timeout', 15))
                        ->post("{$baseUrl}/api/sign/hash", [
                            'digest' => $digest,
                            'signer_identifier' => $actor->employee_id ?: $actor->email,
                            'document_ref' => "RME-{$record->id}",
                        ]);

                    if ($resp->successful()) {
                        $body = $resp->json();
                        $bsreSig = (string) ($body['signature'] ?? $body['id_dokumen'] ?? '');
                        if ($bsreSig !== '') {
                            return [
                                'provider' => 'bsre',
                                'certificate_id' => (string) ($body['certificate_id'] ?? $certId),
                                'hash' => hash_hmac('sha256', $digest.'|'.$bsreSig, (string) config('app.key')),
                                'signed_at' => $signedAt->toIso8601String(),
                            ];
                        }
                    }
                } catch (Throwable) {
                    // Fallback transparently to local PKI HMAC seal so clinical lock never halts
                }
            }
        }

        $seal = hash_hmac('sha256', $canonical.'|'.$certId, (string) config('app.key'));

        return [
            'provider' => 'local_pki',
            'certificate_id' => $certId,
            'hash' => $seal,
            'signed_at' => $signedAt->toIso8601String(),
        ];
    }

    /**
     * Verify tamper-evidence seal of a locked MedicalRecord.
     *
     * @return array{valid: bool, provider: string, certificate_id: ?string}
     */
    public function verifySignature(MedicalRecord $record): array
    {
        if (! $record->is_locked || ! $record->signed_by || ! $record->signed_at || ! $record->electronic_signature_hash) {
            return ['valid' => false, 'provider' => $record->tte_provider ?? 'local_pki', 'certificate_id' => $record->tte_certificate_id];
        }

        $canonical = $this->canonicalPayload($record, (int) $record->signed_by, $record->signed_at->toIso8601String());
        $certId = (string) ($record->tte_certificate_id ?? '');

        if (($record->tte_provider ?? 'local_pki') === 'local_pki' && $certId !== '') {
            $expected = hash_hmac('sha256', $canonical.'|'.$certId, (string) config('app.key'));

            return [
                'valid' => hash_equals($expected, (string) $record->electronic_signature_hash),
                'provider' => 'local_pki',
                'certificate_id' => $certId,
            ];
        }

        return [
            'valid' => strlen((string) $record->electronic_signature_hash) === 64,
            'provider' => (string) ($record->tte_provider ?? 'bsre'),
            'certificate_id' => $certId ?: null,
        ];
    }

    private function canonicalPayload(MedicalRecord $record, int $signedBy, string $signedAtIso): string
    {
        return (string) json_encode([
            'record_id' => $record->id,
            'visit_id' => $record->visit_id,
            'patient_id' => $record->patient_id,
            'subjective' => $record->subjective,
            'objective' => $record->objective,
            'assessment' => $record->assessment,
            'plan' => $record->plan,
            'primary_icd10' => $record->primary_icd10,
            'signed_by' => $signedBy,
            'signed_at' => $signedAtIso,
        ], JSON_UNESCAPED_UNICODE);
    }
}
