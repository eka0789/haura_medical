<?php

return [
    'tte' => [
        'provider' => env('TTE_PROVIDER', 'local_pki'), // local_pki | bsre
        'bsre' => [
            'base_url' => env('BSRE_BASE_URL', ''),
            'username' => env('BSRE_USERNAME', ''),
            'password' => env('BSRE_PASSWORD', ''),
            'timeout' => (int) env('BSRE_TIMEOUT', 15),
            'verify_ssl' => filter_var(env('BSRE_VERIFY_SSL', true), FILTER_VALIDATE_BOOLEAN),
        ],
    ],
    'hospital' => [
        'code' => env('SIMRS_HOSPITAL_CODE', 'RS-001'),
        'name' => env('APP_NAME', 'HAURA MEDICAL'),
        'type' => env('SIMRS_HOSPITAL_TYPE', 'UMUM'), // A, B, C, D, KHUSUS
        'kemkes_code' => env('BPJS_MEDICAL_RECORD_KEMENKES_CODE', '3201001'),
    ],
    'safety' => [
        'critical_value_sla_minutes' => (int) env('SIMRS_CRITICAL_VALUE_SLA_MINUTES', 30),
        'tbak_sla_hours' => (int) env('SIMRS_TBAK_SLA_HOURS', 24),
    ],
    'privacy' => [
        'retention_years' => (int) env('SIMRS_RME_RETENTION_YEARS', 25),
        'break_glass_ttl_hours' => (int) env('SIMRS_BREAK_GLASS_TTL_HOURS', 4),
    ],
    'pacs' => [
        'base_url' => env('PACS_VIEWER_BASE_URL', 'https://pacs.rs.local'),
        'allowed_hosts' => array_values(array_filter(array_map(
            static fn (string $h) => strtolower(trim($h)),
            explode(',', (string) env('PACS_ALLOWED_HOSTS', 'pacs.rs.local,orthanc.rs.local,127.0.0.1,localhost'))
        ))),
    ],
];
