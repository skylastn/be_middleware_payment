<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Backoffice OTP login
    |--------------------------------------------------------------------------
    |
    | Codes are stored hashed in Redis. These values are read through config()
    | everywhere so `php artisan config:cache` keeps working.
    |
    */
    'otp' => [
        'ttl_minutes' => (int) env('ADMIN_OTP_TTL_MINUTES', 10),
        'resend_cooldown_seconds' => (int) env('ADMIN_OTP_RESEND_COOLDOWN_SECONDS', 60),

        // Codes that may be issued per email per day (the first request counts).
        'max_per_day' => (int) env('ADMIN_OTP_MAX_PER_DAY', 3),
        'max_attempts' => (int) env('ADMIN_OTP_MAX_ATTEMPTS', 5),

        // Local/testing convenience only: include the code in the API response.
        'expose_code' => (bool) env('ADMIN_OTP_EXPOSE_CODE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Backoffice Sanctum token lifetime
    |--------------------------------------------------------------------------
    */
    'token' => [
        'ttl_minutes' => (int) env('BACKOFFICE_TOKEN_TTL_MINUTES', 2880),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin account seeding
    |--------------------------------------------------------------------------
    |
    | Used by AdminSeeder. The password has no default on purpose: seeding an
    | admin with a well-known password is how deployments get compromised.
    |
    */
    'seed' => [
        'email' => env('ADMIN_EMAIL', 'admin@gmail.com'),
        'name' => env('ADMIN_NAME', 'Administrator'),
        'password' => env('ADMIN_PASSWORD'),
    ],
];
