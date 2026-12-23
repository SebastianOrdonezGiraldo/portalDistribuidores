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

    'search' => [
        'engine' => env('SEARCH_ENGINE', 'postgres'),
        'meilisearch_host' => env('MEILISEARCH_HOST'),
        'meilisearch_key' => env('MEILISEARCH_KEY'),
    ],

    // Meta Cloud API. Each advisor sends from their own number (commercial_advisors).
    'whatsapp' => [
        'enabled' => filter_var(env('WHATSAPP_ENABLED', false), FILTER_VALIDATE_BOOL),
        'token' => env('WHATSAPP_TOKEN'),
        'version' => env('WHATSAPP_API_VERSION', 'v24.0'),
        'back_in_stock_template' => env('WHATSAPP_BACK_IN_STOCK_TEMPLATE', 'aviso_producto_disponible'),
        'template_language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'es'),
        // Outside production, the only numbers that may receive a message (57 + mobile).
        'allowed_recipients' => array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) env('WHATSAPP_ALLOWED_RECIPIENTS', '')),
        ))),
    ],

    'google_analytics' => [
        'measurement_id' => env('GOOGLE_ANALYTICS_MEASUREMENT_ID'),
    ],

    'turnstile' => [
        'enabled' => filter_var(env('TURNSTILE_ENABLED', false), FILTER_VALIDATE_BOOL),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

];
