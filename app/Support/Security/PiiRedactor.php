<?php

namespace App\Support\Security;

class PiiRedactor
{
    /**
     * Keys containing sensitive PII, PHI, or secrets that must be masked before logging.
     *
     * @var array<int, string>
     */
    private const SENSITIVE_KEYS = [
        'password',
        'secret',
        'secret_key',
        'client_secret',
        'key',
        'user_key',
        'token',
        'access_token',
        'api_key',
        'nik',
        'noktp',
        'nokartu',
        'nomorkartu',
        'nokapst',
        'bpjs_no',
        'medical_record_no',
        'norm',
        'nohp',
        'notelepon',
        'phone',
        'email',
        'nama',
        'nama_pasien',
        'namapeserta',
        'patient_name',
        'emergency_contact_name',
        'emergency_contact_phone',
        'alamat',
        'address',
        'tgllahir',
        'birth_date',
        'birthdate',
        'subjective',
        'objective',
        'assessment',
        'plan',
        'nursing_notes',
        'discharge_summary',
        'kiosk_token',
        'authorization',
        'cookie',
        'datamR',
        'datamr',
        'data_mr',
        'encrypted_payload',
        'gzip_payload',
    ];

    public static function redact(mixed $value): mixed
    {
        if (is_object($value)) {
            $value = json_decode(json_encode($value), true);
        }

        if (! is_array($value)) {
            return is_string($value) ? self::maskPiiPattern($value) : $value;
        }

        $systemContext = strtolower((string) ($value['system'] ?? ''));
        $isSensitiveFhirSystem = $systemContext !== '' && (
            str_contains($systemContext, 'nik')
            || str_contains($systemContext, 'bpjs')
            || str_contains($systemContext, 'phone')
            || str_contains($systemContext, 'telecom')
            || str_contains($systemContext, 'kk')
        );

        $redacted = [];

        foreach ($value as $k => $v) {
            $normalizedKey = strtolower((string) $k);

            if (self::isSensitiveKey($normalizedKey) || ($isSensitiveFhirSystem && $normalizedKey === 'value')) {
                $redacted[$k] = self::maskScalar($v, $normalizedKey);

                continue;
            }

            if ($normalizedKey === 'name' && is_array($v)) {
                $redacted[$k] = self::redactFhirHumanName($v);

                continue;
            }

            if (is_array($v) || is_object($v)) {
                $redacted[$k] = self::redact($v);
            } elseif (is_string($v)) {
                $redacted[$k] = self::maskPiiPattern($v);
            } else {
                $redacted[$k] = $v;
            }
        }

        return $redacted;
    }

    private static function redactFhirHumanName(array $names): array
    {
        return array_map(function ($entry) {
            if (is_string($entry)) {
                return self::maskString($entry, 2, 1);
            }
            if (! is_array($entry)) {
                return $entry;
            }
            foreach (['text', 'family'] as $field) {
                if (isset($entry[$field]) && is_string($entry[$field])) {
                    $entry[$field] = self::maskString($entry[$field], 2, 1);
                }
            }
            if (isset($entry['given']) && is_array($entry['given'])) {
                $entry['given'] = array_map(fn ($g) => is_string($g) ? self::maskString($g, 2, 1) : $g, $entry['given']);
            }

            return $entry;
        }, $names);
    }

    private static function maskPiiPattern(string $value): string
    {
        if (preg_match('/^(1[1-9]|21|[37][1-6]|5[1-3]|6[1-5]|[89][12])\d{14}$/', $value)) {
            return self::maskString($value, 3, 2) ?? '[REDACTED]';
        }
        if (preg_match('/^(\+628|08)\d{8,11}$/', $value)) {
            return self::maskString($value, 3, 2) ?? '[REDACTED]';
        }

        return $value;
    }

    public static function maskString(?string $value, int $prefix = 2, int $suffix = 2): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $len = mb_strlen($value);
        if ($len <= ($prefix + $suffix)) {
            return str_repeat('*', $len);
        }

        return mb_substr($value, 0, $prefix)
            .str_repeat('*', min(12, $len - $prefix - $suffix))
            .mb_substr($value, -$suffix);
    }

    private static function isSensitiveKey(string $normalizedKey): bool
    {
        foreach (self::SENSITIVE_KEYS as $sensitive) {
            $target = strtolower($sensitive);
            if ($normalizedKey === $target || str_contains($normalizedKey, 'password') || str_contains($normalizedKey, 'secret') || str_contains($normalizedKey, 'token')) {
                return true;
            }
        }

        return false;
    }

    private static function maskScalar(mixed $value, string $key): mixed
    {
        if (is_array($value)) {
            return '[REDACTED_ARRAY('.count($value).')]';
        }

        if ($value === null || $value === '') {
            return $value;
        }

        $str = (string) $value;

        if (str_contains($key, 'secret') || str_contains($key, 'password') || str_contains($key, 'token') || str_contains($key, 'key') || str_contains($key, 'datamr') || str_contains($key, 'payload')) {
            return '[REDACTED]';
        }

        return self::maskString($str, 3, 2);
    }
}
