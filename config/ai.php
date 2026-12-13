<?php

return [
    'enabled' => filter_var(env('AI_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'provider' => env('AI_PROVIDER', 'deterministic'), // deterministic | ollama | gemini | openai
    'require_deidentification' => filter_var(env('AI_REQUIRE_DEIDENTIFICATION', true), FILTER_VALIDATE_BOOLEAN),
    'timeout' => (int) env('AI_TIMEOUT', 15),

    'ollama' => [
        'base_url' => rtrim((string) env('AI_OLLAMA_BASE_URL', 'http://127.0.0.1:11434'), '/'),
        'model' => env('AI_OLLAMA_MODEL', 'qwen2.5:7b'),
    ],

    'gemini' => [
        'base_url' => rtrim((string) env('AI_GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'), '/'),
        'api_key' => env('AI_GEMINI_API_KEY', ''),
        'model' => env('AI_GEMINI_MODEL', 'gemini-2.5-flash'),
    ],

    'openai' => [
        'base_url' => rtrim((string) env('AI_OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/'),
        'api_key' => env('AI_OPENAI_API_KEY', ''),
        'model' => env('AI_OPENAI_MODEL', 'gpt-4o-mini'),
    ],
];
