<?php

namespace App\Domain\Privacy\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\Privacy\Models\ConsentRecord;
use App\Support\Api\DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Optional, purpose-specific marketing consent (PRIV-01, MOB-C03). Off unless the person turns it on;
 * withdrawing is always allowed, even for a suspended or deletion-pending account. Every change is kept.
 * Senders must ask has() before any marketing message.
 */
class ConsentService
{
    public const PURPOSES = ['marketing_sms', 'marketing_push', 'marketing_email'];

    public function __construct(private readonly AuditLog $audit) {}

    /** @return list<array{purpose: string, granted: bool, changed_at: string|null}> */
    public function current(User $user): array
    {
        $latest = ConsentRecord::query()->where('user_id', $user->id)
            ->orderByDesc('created_at')->orderByDesc('id')->get()->unique('purpose')->keyBy('purpose');

        return array_map(fn (string $p) => [
            'purpose' => $p,
            'granted' => (bool) $latest->get($p)?->granted,
            'changed_at' => $latest->get($p)?->created_at->utc()->toIso8601ZuluString(),
        ], self::PURPOSES);
    }

    public function has(User $user, string $purpose): bool
    {
        return $user->isActive() && (bool) ConsentRecord::query()->where('user_id', $user->id)->where('purpose', $purpose)
            ->orderByDesc('created_at')->orderByDesc('id')->value('granted');
    }

    /** @return array{purpose: string, granted: bool, changed_at: string|null} */
    public function set(User $user, string $purpose, bool $granted, string $source, string $locale): array
    {
        if (! in_array($purpose, self::PURPOSES, true)) {
            throw new DomainException('not_found', 404);
        }
        if ($granted && ! $user->isActive()) {
            throw new DomainException($user->inactiveErrorCode(), 403);
        }

        return DB::transaction(function () use ($user, $purpose, $granted, $source, $locale) {
            // Serialise changes for one person so the "latest row" is well defined.
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $now = collect($this->current($user))->firstWhere('purpose', $purpose);
            if ($now['granted'] === $granted && $now['changed_at'] !== null) {
                return $now; // no change, no new record
            }
            ConsentRecord::query()->create(['user_id' => $user->id, 'purpose' => $purpose, 'granted' => $granted, 'source' => $source, 'locale' => in_array($locale, ['en', 'si', 'ta'], true) ? $locale : 'en']);
            $this->audit->record($granted ? 'consent.granted' : 'consent.withdrawn', $user, $user, ['purpose' => $purpose, 'source' => $source]);

            return collect($this->current($user))->firstWhere('purpose', $purpose);
        });
    }
}
