<?php

namespace App\Domain\Notifications\Support;

/** Every in-app notification kind (mirrors the `notifications_kind` CHECK), for choosing which also go by SMS or email (IW-106). */
final class NotificationKinds
{
    public const ALL = [
        'new_request', 'new_quote', 'quote_accepted', 'quote_declined', 'new_message', 'new_review', 'review_reply',
        'rental_request', 'rental_update', 'rental_message', 'material_order', 'material_update', 'material_message',
        'material_rfq', 'material_quote', 'material_quote_update', 'material_quote_message',
        'labour_request', 'labour_offer', 'labour_update', 'labour_message',
        'property_inquiry', 'property_update', 'property_message', 'lease_update',
        'job_match', 'job_application', 'job_update', 'job_message', 'report_update', 'saved_search_match',
    ];
}
