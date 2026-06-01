<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | The mobile `app-mini` client consumes both the REST API (`api/*`) and
    | the realtime channel-auth endpoint (`api/broadcasting/auth`). Both must
    | be reachable cross-origin from the admin host (over TLS in production).
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => [
        'api/*',
        'broadcasting/auth',
        'broadcasting/user-auth',
        'sanctum/csrf-cookie',
        'up',
    ],

    'allowed_methods' => ['*'],

    /*
    | Origins allowed to call the API + WebSocket auth endpoints. Configure
    | `CORS_ALLOWED_ORIGINS` (comma-separated, e.g. the admin host over TLS:
    | "https://admin.example.com") per environment. Defaults to "*" so local
    | development (Ionic dev server / device webview) works out of the box.
    */
    'allowed_origins' => array_filter(explode(',', env('CORS_ALLOWED_ORIGINS', '*'))),

    'allowed_origins_patterns' => array_filter(explode(',', env('CORS_ALLOWED_ORIGINS_PATTERNS', ''))),

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => (int) env('CORS_MAX_AGE', 0),

    /*
    | Token-based (Bearer) auth does not need credentialed CORS. Enable only
    | if you switch the SPA to Sanctum cookie/stateful mode (then origins must
    | be explicit, not "*"). Controlled via env for flexibility.
    */
    'supports_credentials' => (bool) env('CORS_SUPPORTS_CREDENTIALS', false),

];
