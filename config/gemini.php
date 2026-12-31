<?php

declare(strict_types=1);

return [
    'api_key' => env('GEMINI_API_KEY', ''),
    'api_base' => env('GEMINI_API_BASE', 'https://generativelanguage.googleapis.com/v1beta'),
    'model' => env('GEMINI_MODEL', 'gemini-3.5-flash'),
    'chat_model' => env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash-lite'),
    'chat_complex_model' => env('GEMINI_CHAT_COMPLEX_MODEL', env('GEMINI_ANALYSIS_MODEL', env('GEMINI_MODEL', 'gemini-3.5-flash'))),
    'analysis_model' => env('GEMINI_ANALYSIS_MODEL', env('GEMINI_MODEL', 'gemini-3.5-flash')),
    'summary_model' => env('GEMINI_SUMMARY_MODEL', env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash-lite')),
    'fallback_model' => env('GEMINI_FALLBACK_MODEL', env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash-lite')),
    'embedding_model' => env('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-001'),
    'timeout' => (int) env('GEMINI_TIMEOUT', 60),
    'chat_timeout' => (int) env('GEMINI_CHAT_TIMEOUT', 40),
    'max_output_tokens' => (int) env('GEMINI_MAX_OUTPUT_TOKENS', 2048),
    'chat_max_output_tokens' => (int) env('GEMINI_CHAT_MAX_OUTPUT_TOKENS', 2048),
    'allow_confidential' => filter_var(env('GEMINI_ALLOW_CONFIDENTIAL', false), FILTER_VALIDATE_BOOLEAN),
    'enabled' => env('GEMINI_API_KEY', '') !== '',
];
