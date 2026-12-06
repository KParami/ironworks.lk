<?php

namespace App\Infrastructure\Sms;

/** Test double: keeps messages in memory only (never in logs or the database). */
class FakeSmsGateway implements SmsGateway
{
    /** @var list<array{to:string, message:string}> */
    public array $sent = [];

    public function send(string $e164, string $message): void
    {
        $this->sent[] = ['to' => $e164, 'message' => $message];
    }
}
