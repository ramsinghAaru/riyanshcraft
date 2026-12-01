<?php

$defaultOrigins = 'https://riyanshliving.in,https://www.riyanshliving.in';
if (env('APP_ENV', 'production') !== 'production') {
    $defaultOrigins .= ',http://localhost:8000,http://127.0.0.1:8000,http://localhost:5173,http://127.0.0.1:5173';
}

$origins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', $defaultOrigins))
)));

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $origins,

    'allowed_origins_patterns' => [
        '#^https://([a-z0-9-]+\.)?riyanshliving\.in$#i',
    ],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'],

    'max_age' => 3600,

    'supports_credentials' => true,

];
