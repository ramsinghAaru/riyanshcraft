<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'cashfree' => [
        'app_id' => env('CASHFREE_APP_ID', ''),
        'secret_key' => env('CASHFREE_SECRET_KEY', ''),
        'webhook_secret' => env('CASHFREE_WEBHOOK_SECRET', ''),
        'env' => env('CASHFREE_ENV', 'sandbox'),
        'api_version' => env('CASHFREE_API_VERSION', '2025-01-01'),
        'currency' => 'INR',
    ],

    'meta' => [
        'client_id' => env('META_APP_ID', ''),
        'client_secret' => env('META_APP_SECRET', ''),
        'redirect' => env('META_REDIRECT_URI', '/api/v1/admin/social/oauth/meta/callback'),
        'graph_version' => env('META_GRAPH_VERSION', 'v21.0'),
    ],

    'google_youtube' => [
        'client_id' => env('GOOGLE_YOUTUBE_CLIENT_ID', ''),
        'client_secret' => env('GOOGLE_YOUTUBE_CLIENT_SECRET', ''),
        'redirect' => env('GOOGLE_YOUTUBE_REDIRECT_URI', '/api/v1/admin/social/oauth/youtube/callback'),
    ],

    'x_twitter' => [
        'client_id' => env('X_CLIENT_ID', ''),
        'client_secret' => env('X_CLIENT_SECRET', ''),
        'redirect' => env('X_REDIRECT_URI', '/api/v1/admin/social/oauth/x/callback'),
    ],

    'gemini' => [
        'enabled' => filter_var(env('GEMINI_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'api_key' => env('GEMINI_API_KEY', ''),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 20),
    ],

    'ollama' => [
        'enabled' => filter_var(env('OLLAMA_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'url' => rtrim((string) env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'), '/'),
        'model' => env('OLLAMA_MODEL', 'llama3.2'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 18),
    ],

    'social_media' => [
        'ffmpeg_binary' => env('FFMPEG_BINARY', 'ffmpeg'),
    ],

    'brevo' => [
        'enabled' => filter_var(env('BREVO_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'api_key' => env('BREVO_API_KEY', ''),
        'sender_email' => env('BREVO_SENDER_EMAIL', env('MAIL_FROM_ADDRESS', 'sellers@riyanshliving.in')),
        'sender_name' => env('BREVO_SENDER_NAME', 'RIYANSH LIVING'),
        'webhook_secret' => env('BREVO_WEBHOOK_SECRET', ''),
        'base_url' => rtrim((string) env('BREVO_BASE_URL', 'https://api.brevo.com/v3'), '/'),
    ],

];
