<?php

declare(strict_types=1);

return [
    'csrf_enabled' => (bool) env('CSRF_ENABLED', true),
    'csrf_field' => '_csrf',
    'csrf_header' => 'X-CSRF-TOKEN',
    'csrf_session_key' => '_csrf_token',
    'force_https' => (bool) env('FORCE_HTTPS', false),
    'session_name' => env('SESSION_NAME', 'arsip_pintar_session'),
    'session_lifetime' => (int) env('SESSION_LIFETIME', 120),
    'session_secure' => (bool) env('SESSION_SECURE', false),
    'session_http_only' => (bool) env('SESSION_HTTP_ONLY', true),
    'session_same_site' => env('SESSION_SAME_SITE', 'Lax'),
    'password_algo' => PASSWORD_DEFAULT,
    'rate_limit_per_minute' => (int) env('RATE_LIMIT_PER_MINUTE', 40),
];
