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

    // OpenID Connect login (config/login.php, App\Auth\OidcProvider). The redirect URI is /auth/oidc/callback.
    'oidc' => [
        'base_url' => env('AUTH_OIDC_ISSUER'),
        'client_id' => env('AUTH_OIDC_CLIENT_ID'),
        'client_secret' => env('AUTH_OIDC_CLIENT_SECRET'),
        'redirect' => env('AUTH_OIDC_REDIRECT_URI'),
        'verify_jwt' => true,
    ],

    'exchangerate' => [
        'base_url' => env('EXCHANGE_RATE_BASE_URL', 'https://v6.exchangerate-api.com/v6'),
        'key' => env('EXCHANGE_RATE_API_KEY'),
    ],

    'metalpriceapi' => [
        'base_url' => env('METALPRICE_BASE_URL', 'https://api-eu.metalpriceapi.com/v1/latest'),
        'key' => env('METALPRICE_API_KEY'),
        // Hourly needs a paid plan: ~720 requests/month exceeds the free tier's 100.
        'interval' => env('METALPRICE_FETCH_INTERVAL', 'daily'),
    ],

];
