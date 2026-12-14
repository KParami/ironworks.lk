<?php

namespace App\Infrastructure\Push;

/** Default until a push provider is approved: never sends. */
class NullPushGateway implements PushGateway
{
    public function send(string $token, string $title, string $body, array $data): string
    {
        return self::DISABLED;
    }

    public function enabled(): bool
    {
        return false;
    }
}
