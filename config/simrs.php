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
];
