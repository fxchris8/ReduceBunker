<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'sso' => [
        'base_url' => rtrim((string) env('SSO_BASE_URL', ''), '/'),
        'frontend_url' => rtrim((string) env('SSO_FRONTEND_URL', ''), '/'),
        'client_id' => env('SSO_CLIENT_ID'),
        'client_secret' => env('SSO_CLIENT_SECRET'),
        'callback_url' => env('SSO_CALLBACK_URL'),
        'dev_bypass_enabled' => (bool) env('SSO_DEV_BYPASS_ENABLED', false),
        'dev_bypass_username' => env('SSO_DEV_BYPASS_USERNAME', 'local.dev'),
        'dev_bypass_name' => env('SSO_DEV_BYPASS_NAME', 'Local Developer'),
        'dev_bypass_role' => env('SSO_DEV_BYPASS_ROLE', 'developer'),
    ],
    'bunker_api' => [
        'base_url' => rtrim((string) env('BUNKER_API_BASE_URL',
            'http://ramiris.spil.co.id:3021'), '/'),
        'noon_departure_id' => (int) env('BUNKER_NOON_DEPARTURE_ID', 12),
        'noon_arrival_id' => (int) env('BUNKER_NOON_ARRIVAL_ID', 13),
        'sea_report_id' => (int) env('BUNKER_SEA_REPORT_ID', 16),
        'port_report_id' => (int) env('BUNKER_PORT_REPORT_ID', 14),
    ],

    'maritime_ai' => [
        'enabled' => (bool) env('MARITIME_AI_ENABLED', false),
        'base_url' => rtrim((string) env('MARITIME_AI_BASE_URL', 'https://api.groq.com/openai/v1'), '/'),
        'api_key' => env('MARITIME_AI_API_KEY'),
        'model' => (string) env('MARITIME_AI_MODEL', 'openai/gpt-oss-120b'),
        'reasoning_effort' => (string) env('MARITIME_AI_REASONING_EFFORT', 'low'),
        'timeout' => (int) env('MARITIME_AI_TIMEOUT', 45),
        'cache_ttl_days' => (int) env('MARITIME_AI_CACHE_TTL_DAYS', 30),
        'max_daily_calls' => (int) env('MARITIME_AI_MAX_DAILY_CALLS', 50),
    ],

];
