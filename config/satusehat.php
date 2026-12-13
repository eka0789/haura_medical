<?php

return [
    'env' => env('SATUSEHAT_ENV', 'DEV'), // 'DEV', 'STG', atau 'PROD'
    'auto_sync' => filter_var(env('SATUSEHAT_AUTO_SYNC', false), FILTER_VALIDATE_BOOLEAN),

    'dev' => [
        'auth_url' => env('SATUSEHAT_DEV_AUTH_URL', 'https://api-satusehat-dev.dto.kemkes.go.id/oauth2/v1'),
        'fhir_url' => env('SATUSEHAT_DEV_FHIR_URL', 'https://api-satusehat-dev.dto.kemkes.go.id/fhir-r4/v1'),
        'client_id' => env('SATUSEHAT_DEV_CLIENT_ID'),
        'client_secret' => env('SATUSEHAT_DEV_CLIENT_SECRET'),
        'org_id' => env('SATUSEHAT_DEV_ORG_ID'),
        'bpjs_org_id' => env('SATUSEHAT_DEV_BPJS_ORG_ID'),
    ],

    'stg' => [
        'auth_url' => env('SATUSEHAT_STG_AUTH_URL', env('SATUSEHAT_DEV_AUTH_URL', 'https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1')),
        'fhir_url' => env('SATUSEHAT_STG_FHIR_URL', env('SATUSEHAT_DEV_FHIR_URL', 'https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1')),
        'client_id' => env('SATUSEHAT_STG_CLIENT_ID', env('SATUSEHAT_DEV_CLIENT_ID')),
        'client_secret' => env('SATUSEHAT_STG_CLIENT_SECRET', env('SATUSEHAT_DEV_CLIENT_SECRET')),
        'org_id' => env('SATUSEHAT_STG_ORG_ID', env('SATUSEHAT_DEV_ORG_ID')),
        'bpjs_org_id' => env('SATUSEHAT_STG_BPJS_ORG_ID', env('SATUSEHAT_DEV_BPJS_ORG_ID')),
    ],

    'prod' => [
        'auth_url' => env('SATUSEHAT_PROD_AUTH_URL', 'https://api-satusehat.dto.kemkes.go.id/oauth2/v1'),
        'fhir_url' => env('SATUSEHAT_PROD_FHIR_URL', 'https://api-satusehat.dto.kemkes.go.id/fhir-r4/v1'),
        'client_id' => env('SATUSEHAT_PROD_CLIENT_ID'),
        'client_secret' => env('SATUSEHAT_PROD_CLIENT_SECRET'),
        'org_id' => env('SATUSEHAT_PROD_ORG_ID'),
        'bpjs_org_id' => env('SATUSEHAT_PROD_BPJS_ORG_ID'),
    ],

    'http' => [
        'timeout' => (int) env('SATUSEHAT_TIMEOUT', 20),
        'connect_timeout' => (int) env('SATUSEHAT_CONNECT_TIMEOUT', 5),
        'verify_ssl' => filter_var(env('SATUSEHAT_VERIFY_SSL', true), FILTER_VALIDATE_BOOLEAN),
        'max_retries' => (int) env('SATUSEHAT_MAX_RETRIES', 2),
    ],
];
