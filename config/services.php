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

    'socket' => [
        'api_url' => env('SOCKET_API_URL'),
    ],

    'bank_agi' => [
        'allowed_hosts' => array_values(array_filter(array_map('trim', explode(',', env('BANK_AGI_ALLOWED_HOSTS', 'bagiapisandbox.ag.co.id'))))),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_REDIRECT_URI'),
        'allowed_domains' => array_values(array_filter(array_map(
            static fn (string $domain): string => strtolower(ltrim(trim($domain), '@')),
            explode(',', (string) env('GOOGLE_ALLOWED_DOMAINS', ''))
        ))),
    ],

];
