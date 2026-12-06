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

    'preflight' => [
        'min_postgres_major' => 15,
        'required_extensions' => ['btree_gist', 'pg_trgm', 'citext'],
        // HTTPS endpoints checked by `php artisan ironworks:preflight --outbound`.
        // Only public health/sandbox URLs; never URLs that carry keys.
        'outbound_urls' => array_filter(explode(',', (string) env('IRONWORKS_PREFLIGHT_URLS', 'https://fcm.googleapis.com/'))),
    ],
];
