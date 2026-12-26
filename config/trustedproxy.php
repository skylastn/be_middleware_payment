<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Set TRUSTED_PROXIES to a comma-separated list of reverse proxy / load
    | balancer IP addresses or CIDRs (e.g. "10.0.0.0/8,172.16.0.0/12").
    | Defaults to "*" to preserve existing deployments behind managed proxies.
    |
    */

    'proxies' => env('TRUSTED_PROXIES', '*'),

];
