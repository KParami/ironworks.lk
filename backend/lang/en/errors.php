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
        'reauth_required' => 'For your security, sign in again and then repeat this request.',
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
        'deletion_pending' => 'Your account is scheduled for deletion. Cancel the deletion to use IRONWORKS.LK again.',
        'deletion_not_allowed' => 'This account cannot be deleted in its current state.',
        'deletion_not_pending' => 'There is no deletion to cancel, or the recovery period has ended.',
        'last_owner' => 'You are the only owner of a business. Add another owner or close the business before deleting your account.',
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
    'file' => [
        'type_not_allowed' => 'This file type is not allowed here. Use JPG, PNG or WebP photos, or PDF documents where allowed.',
        'too_large' => 'This file is too large. Photos and documents up to 20 MB; profile photos up to 5 MB.',
        'type_mismatch' => 'This file is not what its type says. Choose a real photo or PDF.',
        'image_invalid' => 'This picture could not be read. Try another photo.',
        'image_too_large' => 'This picture has too many pixels. Please use a smaller photo.',
        'unsafe_pdf' => 'This PDF contains scripts or embedded files and cannot be accepted. Save it again as a plain PDF.',
        'pdf_invalid' => 'This PDF looks damaged or incomplete. Please try again.',
        'empty' => 'The file was empty. Please choose the file again.',
        'processing_unavailable' => 'Photos cannot be processed right now. Please try again later.',
        'already_uploaded' => 'This upload was already used. Start a new upload.',
        'intent_expired' => 'This upload link has expired. Start a new upload.',
        'not_ready' => 'This file is still being checked for safety and cannot be opened yet.',
    ],
    'staff_change' => [
        'invalid' => 'This change request is not valid.',
        'self' => 'You cannot change your own roles. Ask another security admin.',
        'no_effect' => 'This would not change anything (the role is already in that state).',
        'reason_required' => 'Give a reason of at least 10 characters.',
        'not_pending' => 'This request has already been decided or withdrawn.',
        'self_approval' => 'You cannot approve your own request or a change about yourself.',
    ],
    'config' => [
        'schedule_in_past' => 'The go-live time must be in the future.',
        'no_changes' => 'This draft does not change anything compared with what is live.',
        'not_draft' => 'This version can no longer be edited or submitted.',
        'invalid' => 'Some settings are not valid. Open the draft and correct them.',
    ],
    'provider' => [
        'required' => 'This needs an active service provider profile. Switch to a provider profile or finish verification first.',
    ],
    'feature' => [
        'disabled' => 'This part of IRONWORKS.LK is switched off at the moment. Your existing work stays available.',
    ],
    'app' => [
        'update_required' => 'Please update the app to use this feature.',
    ],
    'hold' => [
        'invalid' => 'This hold is not valid.',
        'subject_not_found' => 'No record with that ID.',
        'already_held' => 'This record already has an active hold.',
        'review_date' => 'The review date must be in the future and within two years.',
        'already_released' => 'This hold was already released.',
    ],
    'privacy' => [
        'invalid_type' => 'Choose what kind of request this is.',
        'details_required' => 'Please describe what should be corrected (at least 10 characters).',
        'request_open' => 'You already have an open request of this kind. We will answer it first.',
        'not_open' => 'This request is not open any more.',
        'not_assigned' => 'Only the staff member handling this request can close it.',
        'invalid_outcome' => 'Choose completed or rejected.',
    ],
];
