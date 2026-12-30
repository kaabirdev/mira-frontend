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
    | By default the admin panel only answers on ADMIN_HOST, a dedicated
    | subdomain that points at the same application. Leave ADMIN_HOST empty
    | (or equal to the public host) to mount the panel at ADMIN_PATH on the
    | main domain instead. That single-host mode is what localhost and IP
    | installs use so the admin works without extra DNS.
    */
    'admin_host' => env('ADMIN_HOST', 'admin.mira.local'),
    'admin_path' => trim((string) env('ADMIN_PATH', 'admin'), '/'),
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
    | Outbound HTTP
    |--------------------------------------------------------------------------
    | Optional path to a CA certificate bundle for outbound HTTPS requests
    | (payment gateways, webhook delivery). When empty Mira auto-detects the
    | PHP/OS trust store and falls back to the bundled Mozilla CA bundle.
    */
    'http' => [
        'ca_bundle' => env('MIRA_CA_BUNDLE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | CMS
    |--------------------------------------------------------------------------
    */
    'page_cache_ttl' => (int) env('MIRA_PAGE_CACHE_TTL', 300),
    'structured_data' => true,
];
