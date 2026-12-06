<?php

namespace App\Infrastructure\Sms;

/** Adapter for SMS providers (API-08). The real provider is added only after owner approval (OD-10). */
interface SmsGateway
{
    /** @throws SmsUnavailable when the message cannot be handed to the provider */
    public function send(string $e164, string $message): void;
}
