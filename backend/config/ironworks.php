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
        // Where security alerts are emailed (break-glass use, broken audit chain). Empty = log only.
        'alert_email' => (string) env('IRONWORKS_SECURITY_ALERT_EMAIL', ''),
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

    // Host names for the separate web surfaces (SUR-01..04). Admin is only served on its own host.
    'hosts' => [
        'admin' => env('IRONWORKS_ADMIN_HOST', 'admin.localhost'),
    ],

    // Public website sign-in (IW-050): server-side session cookie bound to an auth session (revocable from the app).
    'web' => [
        'idle_days' => 14,                // signed out after 14 days without a visit
        'absolute_days' => 30,            // and always 30 days after sign-in (same as the app's refresh token)
    ],

    // Staff (admin console) sign-in rules: password + TOTP, separate guard (SUR-03, SEC-01, ADR-015).
    'staff' => [
        'idle_minutes' => 30,             // signed out after 30 minutes without activity
        'absolute_hours' => 12,           // signed out 12 hours after sign-in, whatever happens
        'step_up_minutes' => 10,          // sensitive actions need a fresh code within 10 minutes
        'pending_minutes' => 5,           // time between correct password and MFA code
        'max_failed_logins' => 10,        // then the account is locked
        'lock_minutes' => 15,
        'per_ip_email_per_minute' => 5,   // throttle on top of the lock
        'mfa_enrol_days' => 3,            // a new account must enrol MFA within 3 days, then re-issue
        'totp_window' => 1,               // accept the previous/next 30-second step (clock drift)
        'recovery_codes' => 10,
        'min_password_length' => 12,
        'issuer' => 'IRONWORKS.LK',
    ],

    // Private files (SEC-05, ADR-007). Stored outside the web root; never public URLs.
    'files' => [
        'disk' => 'ironworks_files',
        // Malware scanner: 'null' = nothing is ever released from quarantine (safe default, production
        // until OD-12 is decided). 'fake' = local/testing only. A real adapter is added after OD-12.
        'scanner' => env('IRONWORKS_FILE_SCANNER') ?: 'null',
        'upload_ttl_minutes' => 15,
        'download_ttl_seconds' => 300,           // T-07: signed links at most 5 minutes
        'max_bytes' => 20 * 1024 * 1024,
        'max_avatar_bytes' => 5 * 1024 * 1024,
        'max_image_pixels' => 40_000_000,        // refuse "decompression bomb" images
        'intents_per_user_per_hour' => 60,
    ],

    // Driver names: Laravel's env() turns the word null into PHP null, so an empty/"null" value is normalised to the
    // string 'null' here (IW-108). Otherwise `X_DRIVER=null` in .env looked like a configured driver to some checks.
    'push' => [
        // null = nothing is sent (safe default). 'fcm' needs the owner's Firebase project (IW-104): project id and the path
        // of a service-account key file kept outside the web root and outside Git. 'fake' only in local/testing.
        'driver' => env('IRONWORKS_PUSH_DRIVER') ?: 'null',
        'fcm_project' => env('IRONWORKS_FCM_PROJECT', ''),
        'fcm_credentials' => env('IRONWORKS_FCM_CREDENTIALS', ''),
    ],

    'sms' => [
        // null = no provider (safe default). 'notifylk' (IW-105) only after the owner chooses the provider (OD-10) and
        // approves in writing; credentials live only in the server .env.
        'driver' => env('IRONWORKS_SMS_DRIVER') ?: 'null',
        'notifylk' => [
            'user_id' => env('IRONWORKS_NOTIFYLK_USER_ID', ''),
            'api_key' => env('IRONWORKS_NOTIFYLK_API_KEY', ''),
            'sender_id' => env('IRONWORKS_NOTIFYLK_SENDER_ID', ''),
        ],
    ],

    'preflight' => [
        'min_postgres_major' => 15,
        'required_extensions' => ['btree_gist', 'pg_trgm', 'citext'],
        // HTTPS endpoints checked by `php artisan ironworks:preflight --outbound`.
        // Only public health/sandbox URLs; never URLs that carry keys.
        'outbound_urls' => array_filter(explode(',', (string) env('IRONWORKS_PREFLIGHT_URLS', 'https://fcm.googleapis.com/'))),
    ],
];
