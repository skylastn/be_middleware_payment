<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Public payment page
    |--------------------------------------------------------------------------
    |
    | Base URL of the hosted payment page the customer is redirected to.
    | Read via config() so it survives `php artisan config:cache`.
    |
    */
    'url' => env('PAYMENT_URL'),

    /*
    |--------------------------------------------------------------------------
    | Default gateway mode
    |--------------------------------------------------------------------------
    |
    | When a request does not carry an explicit mode, IS_DEFAULT_SANDBOX=false
    | means sandbox. Only set this to true once production credentials are in
    | place for every gateway.
    |
    */
    'default_sandbox' => (bool) env('IS_DEFAULT_SANDBOX', false),
];
