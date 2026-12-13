<?php

namespace App\Services\Ai;

use App\Models\Simrs\Patient;

class PhiDeidentifier
{
    public static function deidentifyText(string $text, ?Patient $patient = null): string
    {
        if ($text === '') {
            return '';
        }

        $clean = $text;

        if ($patient) {
            foreach ([
                $patient->nik => '[NIK_REDACTED]',
                $patient->bpjs_no => '[BPJS_REDACTED]',
                $patient->medical_record_no => '[RM_REDACTED]',
                $patient->phone => '[PHONE_REDACTED]',
                $patient->emergency_contact_phone => '[PHONE_REDACTED]',
                $patient->address => '[ADDRESS_REDACTED]',
                $patient->name => '[PASIEN]',
                $patient->emergency_contact_name => '[KELUARGA_PASIEN]',
            ] as $secret => $placeholder) {
                $val = trim((string) $secret);
                if ($val !== '' && strlen($val) >= 3) {
                    $clean = str_ireplace($val, $placeholder, $clean);
                }
            }
        }

        // Pattern-based scrubbing for Indonesian NIK (16 digits), BPJS (13 digits), RM codes, phone, and emails
        $patterns = [
            '/\b\d{16}\b/' => '[NIK_REDACTED]',
            '/\b\d{13}\b/' => '[BPJS_REDACTED]',
            '/\bRM-\d{4,}-\d+\b/i' => '[RM_REDACTED]',
            '/(?:\+62|62|0)8\d{7,11}\b/' => '[PHONE_REDACTED]',
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i' => '[EMAIL_REDACTED]',
        ];

        foreach ($patterns as $regex => $replacement) {
            $clean = preg_replace($regex, $replacement, $clean) ?? $clean;
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function deidentifyArray(array $data, ?Patient $patient = null): array
    {
        $sensitiveKeys = ['nik', 'bpjs_no', 'nomorkartu', 'no_kartu', 'phone', 'nohp', 'address', 'patient_name', 'nama_pasien', 'medical_record_no', 'norm', 'email'];
        $sanitized = [];

        foreach ($data as $key => $value) {
            $lower = strtolower((string) $key);
            if (in_array($lower, $sensitiveKeys, true)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = self::deidentifyArray($value, $patient);
            } elseif (is_string($value)) {
                $sanitized[$key] = self::deidentifyText($value, $patient);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    public static function containsRawPhi(string $text, ?Patient $patient = null): bool
    {
        if (preg_match('/\b\d{16}\b/', $text) === 1 || preg_match('/\b\d{13}\b/', $text) === 1) {
            return true;
        }

        if ($patient) {
            foreach ([$patient->nik, $patient->bpjs_no, $patient->name, $patient->phone] as $val) {
                $str = trim((string) $val);
                if ($str !== '' && strlen($str) >= 4 && stripos($text, $str) !== false) {
                    return true;
                }
            }
        }

        return false;
    }
}
