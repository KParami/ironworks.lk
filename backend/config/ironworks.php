<?php

// Project-specific settings. Secrets never go here — only env() lookups with safe defaults.
return [
    'locales' => ['en', 'si', 'ta'],
    'display_timezone' => 'Asia/Colombo', // stored times are UTC (BR-05)
    'currency' => 'LKR',

    'security' => [
        // Turn on only after HTTPS is verified on the real host (docs/planning/03 P-11).
        'hsts_enabled' => (bool) env('IRONWORKS_HSTS', false),
        // Separate secret for phone lookup hashes; required in production (PhoneHasher).
        'lookup_key' => (string) env('IRONWORKS_LOOKUP_KEY', ''),
    ],

    'otp' => [
        'ttl_seconds' => 300,
        'resend_cooldown_seconds' => 60,
        'max_attempts' => 5,
        'per_phone_per_hour' => 5,
        'per_ip_per_hour' => 20,
        // Hard daily ceiling on codes sent, to cap SMS spend and abuse (SEC-06, R-05).
        'daily_sms_cap' => (int) env('IRONWORKS_OTP_DAILY_CAP', 500),
        // Non-production only, reserved test numbers only (TestNumbers). Ignored in production.
        'test_code' => env('IRONWORKS_TEST_OTP'),
        // Reserved synthetic range +94700000000..+94700009999 (CLAUDE.md §5). Code-only setting, not env.
        'reserved_pattern' => '/^\+9470000\d{4}$/',
    ],

    'tokens' => [
        'access_ttl_seconds' => 900,          // 15 minutes (ADR-004)
        'refresh_ttl_seconds' => 2592000,     // 30 days
    ],

    'sms' => [
        // null = no provider (safe default). A real provider adapter is added after OD-10.
        'driver' => env('IRONWORKS_SMS_DRIVER', 'null'),
    ],

    'preflight' => [
        'min_postgres_major' => 15,
        'required_extensions' => ['btree_gist', 'pg_trgm', 'citext'],
        // HTTPS endpoints checked by `php artisan ironworks:preflight --outbound`.
        // Only public health/sandbox URLs; never URLs that carry keys.
        'outbound_urls' => array_filter(explode(',', (string) env('IRONWORKS_PREFLIGHT_URLS', 'https://fcm.googleapis.com/'))),
    ],
];
