<?php

namespace App\Infrastructure\Sms;

/** Default until a provider is approved: never sends, so no real person can receive anything. */
class NullSmsGateway implements SmsGateway
{
    public function send(string $e164, string $message): void
    {
        throw new SmsUnavailable('No SMS provider configured.');
    }
}
