<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cabeceras HTTP de Seguridad (OWASP A05: Security Misconfiguration)
    |--------------------------------------------------------------------------
    |
    | Política defensiva aplicada globalmente por SecurityHeadersMiddleware.
    | Todas las opciones pueden ajustarse por entorno sin tocar código.
    |
    */

    'headers' => [
        'enabled' => (bool) env('SECURITY_HEADERS_ENABLED', true),
        'frame_options' => env('SECURITY_FRAME_OPTIONS', 'DENY'),
        'content_type_options' => 'nosniff',
        'referrer_policy' => env('SECURITY_REFERRER_POLICY', 'strict-origin-when-cross-origin'),
        'permissions_policy' => env(
            'SECURITY_PERMISSIONS_POLICY',
            'camera=(), microphone=(), geolocation=(self), payment=(), usb=()',
        ),
        'cross_origin_opener_policy' => env('SECURITY_COOP', 'same-origin'),
        'permitted_cross_domain_policies' => 'none',
        'remove_powered_by' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Strict Transport Security (HSTS)
    |--------------------------------------------------------------------------
    |
    | Se emite automáticamente cuando la solicitud ingresa por HTTPS o cuando
    | SECURITY_HSTS_FORCE=true (por ejemplo, detrás de un proxy TLS).
    |
    */

    'hsts' => [
        'enabled' => (bool) env('SECURITY_HSTS_ENABLED', true),
        'force' => (bool) env('SECURITY_HSTS_FORCE', false),
        'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
        'include_subdomains' => (bool) env('SECURITY_HSTS_INCLUDE_SUBDOMAINS', true),
        'preload' => (bool) env('SECURITY_HSTS_PRELOAD', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy (CSP)
    |--------------------------------------------------------------------------
    |
    | Compatible con Livewire 4, Alpine.js 3, tipografía local Plus Jakarta Sans
    | (sin CDNs externos) y cartografía OpenStreetMap de Leaflet.js.
    |
    */

    'csp' => [
        'enabled' => (bool) env('SECURITY_CSP_ENABLED', true),
        'directives' => [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
            'object-src' => ["'none'"],
            'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'"],
            'style-src' => ["'self'", "'unsafe-inline'"],
            'img-src' => ["'self'", 'data:', 'blob:', 'https://*.tile.openstreetmap.org'],
            'font-src' => ["'self'", 'data:'],
            'connect-src' => ["'self'", 'https://*.tile.openstreetmap.org'],
            'worker-src' => ["'self'", 'blob:'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting de Autenticación (OWASP A07 / A04)
    |--------------------------------------------------------------------------
    |
    | Umbrales por minuto para frenar fuerza bruta y password spraying en el
    | nodo local CAPS sin afectar la operación simultánea del equipo clínico.
    |
    */

    'rate_limits' => [
        'login_per_account_per_minute' => (int) env('SECURITY_RATE_LIMIT_LOGIN_ACCOUNT', 5),
        'login_per_ip_per_minute' => (int) env('SECURITY_RATE_LIMIT_LOGIN_IP', 20),
        'register_per_minute' => (int) env('SECURITY_RATE_LIMIT_REGISTER', 5),
        'password_reset_per_minute' => (int) env('SECURITY_RATE_LIMIT_PASSWORD_RESET', 5),
        'password_confirm_per_minute' => (int) env('SECURITY_RATE_LIMIT_PASSWORD_CONFIRM', 5),
        'password_update_per_minute' => (int) env('SECURITY_RATE_LIMIT_PASSWORD_UPDATE', 6),
        'two_factor_per_minute' => (int) env('SECURITY_RATE_LIMIT_TWO_FACTOR', 5),
    ],

];
