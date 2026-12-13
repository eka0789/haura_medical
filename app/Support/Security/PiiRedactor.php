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
        'nohp',
        'notelepon',
        'phone',
        'nama',
        'nama_pasien',
        'namapeserta',
        'patient_name',
        'alamat',
        'address',
        'tgllahir',
        'birth_date',
        'birthdate',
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
            return $value;
        }

        $redacted = [];

        foreach ($value as $k => $v) {
            $normalizedKey = strtolower((string) $k);

            if (self::isSensitiveKey($normalizedKey)) {
                $redacted[$k] = self::maskScalar($v, $normalizedKey);

                continue;
            }

            if (is_array($v) || is_object($v)) {
                $redacted[$k] = self::redact($v);
            } else {
                $redacted[$k] = $v;
            }
        }

        return $redacted;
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
