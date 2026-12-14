<?php

namespace App\Infrastructure\Push;

/** Local and automated tests only: keeps what would have been sent. Tokens starting with "dead-" act as uninstalled apps. */
class FakePushGateway implements PushGateway
{
    /** @var list<array{token: string, title: string, body: string, data: array<string, string>}> */
    public static array $sent = [];

    public function send(string $token, string $title, string $body, array $data): string
    {
        if (str_starts_with($token, 'dead-')) {
            return self::INVALID_TOKEN;
        }
        self::$sent[] = ['token' => $token, 'title' => $title, 'body' => $body, 'data' => $data];

        return self::SENT;
    }

    public function enabled(): bool
    {
        return true;
    }
}
