<?php

// Stable API error codes → user-facing messages (docs/api/openapi Error schema).
// Keep keys identical in en, si and ta (tests/Feature/LocalizationFilesTest.php checks this).
return [
    'generic' => 'Something went wrong with this request.',
    'not_found' => 'We could not find what you asked for.',
    'method_not_allowed' => 'This action is not supported here.',
    'rate_limited' => 'Too many attempts. Please wait a moment and try again.',
    'bad_request' => 'The request could not be understood.',
    'conflict' => 'This changed while you were working. Please refresh and try again.',
    'payload_too_large' => 'The file or request is too large.',
    'unsupported_media_type' => 'This file type is not allowed.',
    'service_unavailable' => 'The service is temporarily unavailable. Please try again soon.',
    'auth' => [
        'unauthenticated' => 'Please sign in to continue.',
        'forbidden' => 'You do not have permission to do this.',
    ],
    'validation' => [
        'failed' => 'Please check the highlighted fields.',
    ],
    'server' => [
        'error' => 'Something went wrong on our side. Please try again. If it continues, contact support with the reference number.',
    ],
];
