<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', env('APP_URL', 'http://localhost')))
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Content-Type',
        'X-Requested-With',
        'Authorization',
        'X-API-KEY',
        'X-KIOSK-TOKEN',
        'X-Mock-Mode',
        'X-Mock',
        'Accept',
        'X-CSRF-TOKEN',
        'X-XSRF-TOKEN',
    ],

    'exposed_headers' => [
        'X-Client-Id',
        'X-Quota-Type',
        'X-Quota-Remaining',
        'X-Gateway-Mode',
        'Retry-After',
    ],

    'max_age' => 0,

    'supports_credentials' => true,
];
