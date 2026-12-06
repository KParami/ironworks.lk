<?php

namespace Tests\Feature\Api;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccountService;
use App\Domain\Identity\Services\TokenService;
use Illuminate\Support\Str;

/** Shared helpers: real accounts and real bearer tokens (no test-only auth shortcuts). */
trait ApiTestHelpers
{
    protected function person(string $phone, ?string $name = null): User
    {
        $user = app(AccountService::class)->findOrCreateByPhone($phone);
        if ($name !== null) {
            app(AccountService::class)->setDisplayName($user, $name);
        }

        return $user;
    }

    /** @return array<string, string> */
    protected function as(User $user, bool $idempotent = false): array
    {
        $headers = ['Authorization' => 'Bearer '.app(TokenService::class)->startSession($user, null, null)['access_token']];
        if ($idempotent) {
            $headers['Idempotency-Key'] = 'test-'.Str::random(24);
        }

        return $headers;
    }
}
