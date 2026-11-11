<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Brand
    |--------------------------------------------------------------------------
    */
    'brand' => [
        'name' => env('MIRA_BRAND_NAME', 'Mira'),
        'company' => env('MIRA_COMPANY', 'LazyTown'),
        'tagline' => env('MIRA_TAGLINE', 'Push notification infrastructure'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin panel
    |--------------------------------------------------------------------------
    | The admin panel only answers on this host. In production set
    | ADMIN_HOST=admin.your-domain.com and point DNS at the app.
    */
    'admin_host' => env('ADMIN_HOST', 'admin.mira.local'),
    'admin_allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADMIN_ALLOWED_IPS', ''))))),
    'admin_session_timeout' => (int) env('ADMIN_SESSION_TIMEOUT', 60), // minutes

    /*
    |--------------------------------------------------------------------------
    | Delivery platform behaviour
    |--------------------------------------------------------------------------
    */
    'daily_free_units' => (int) env('MIRA_DAILY_FREE_UNITS', 1000),
    'api_prefix' => 'v1',
    'webhook_tolerance' => 300, // seconds for HMAC timestamp verification
    'key_prefix' => 'mira_sk_',
    'publishable_key_prefix' => 'mira_pk_',

    /*
    |--------------------------------------------------------------------------
    | CMS
    |--------------------------------------------------------------------------
    */
    'page_cache_ttl' => (int) env('MIRA_PAGE_CACHE_TTL', 300),
    'structured_data' => true,
];
