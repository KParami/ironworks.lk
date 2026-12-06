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
        'otp_invalid' => 'That code is wrong or has expired. Request a new code.',
        'token_reused' => 'For your safety you have been signed out. Please sign in again.',
    ],
    'validation' => [
        'failed' => 'Please check the highlighted fields.',
    ],
    'server' => [
        'error' => 'Something went wrong on our side. Please try again. If it continues, contact support with the reference number.',
    ],
    'phone' => [
        'invalid' => 'Enter a Sri Lankan mobile number, for example 07X XXX XXXX.',
    ],
    'actor' => [
        'required' => 'Choose which profile or business you are acting as.',
        'not_found' => 'That profile or business was not found in your account.',
        'not_member' => 'You are not a member of this business.',
        'suspended' => 'This profile is suspended. You can still view existing work, contact support or appeal.',
    ],
    'otp' => [
        'unavailable' => 'We cannot send sign-in codes right now. Please try again later.',
        'test_numbers_only' => 'This test system accepts only the reserved test numbers.',
    ],
    'account' => [
        'suspended' => 'Your account is suspended. You can still view existing work, contact support or appeal.',
        'closed' => 'This account has been closed.',
    ],
    'membership' => [
        'last_owner' => 'A business must always have at least one owner. Add another owner first.',
        'not_invited' => 'This invitation is no longer open.',
        'already_exists' => 'This person is already a member or has a pending invitation.',
    ],
    'role' => [
        'not_allowed_for_owner' => 'This role cannot be used by this type of profile.',
        'suspended' => 'This role is suspended. Contact support to appeal.',
    ],
    'idempotency' => [
        'key_required' => 'Send an Idempotency-Key header (16–64 letters, digits, - or _) with this request.',
        'key_reused' => 'This key was already used for a different request. Use a new key.',
        'in_progress' => 'The same request is still being processed. Please wait a moment.',
    ],
];
