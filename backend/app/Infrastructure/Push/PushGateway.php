<?php

namespace App\Infrastructure\Push;

/** Adapter for app push notifications (IW-104, API-08). A real provider is switched on only after owner approval. */
interface PushGateway
{
    public const SENT = 'sent';

    /** The token no longer belongs to an installed app: forget it. */
    public const INVALID_TOKEN = 'invalid_token';

    /** Temporary failure: may be retried. */
    public const FAILED = 'failed';

    /** No provider configured: nothing leaves the server. */
    public const DISABLED = 'disabled';

    /** @param array<string, string> $data small, non-personal keys only (kind, ids) */
    public function send(string $token, string $title, string $body, array $data): string;

    public function enabled(): bool;
}
