<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Config\Services\ConfigService;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Notifications\Jobs\SendChannelNotice;
use App\Domain\Notifications\Jobs\SendPush;
use App\Domain\Notifications\Models\Notification;
use Illuminate\Support\Collection;

/**
 * In-app notification centre (IW-035, FR-COM-05…07). The centre is the source of truth; push and SMS come later
 * through approved providers (OD-11/OD-12). Data holds IDs and short labels only — never phone, address or message text.
 */
class NotificationService
{
    public function __construct(private readonly ActorAccess $access, private readonly ConfigService $config) {}

    /** @param array<string, string|int|null> $data */
    public function notify(string $actorId, string $kind, array $data, ?string $dedupeKey = null): void
    {
        if ($dedupeKey !== null && Notification::query()->where('actor_id', $actorId)->where('kind', $kind)->whereNull('read_at')
            ->whereRaw("data->>'key' = ?", [$dedupeKey])->exists()) {
            return; // one unread "new message" per conversation is enough
        }
        $n = (new Notification)->forceFill(['actor_id' => $actorId, 'kind' => $kind, 'created_at' => now(), 'data' => $data + ($dedupeKey === null ? [] : ['key' => $dedupeKey])]);
        $n->save();
        // Push to the phones (IW-104) only when a provider is switched on; after the surrounding transaction commits.
        if (config('ironworks.push.driver', 'null') !== 'null') {
            SendPush::dispatch($n->id)->afterCommit();
        }
        // SMS and email (IW-106) only for the kinds the owner ticked. SMS waits until 07:00 when it is quiet time (21:00–07:00).
        $values = $this->config->effectiveValues();
        if ($values['notify.sms.enabled'] && in_array($kind, $values['notify.sms.kinds'], true)) {
            $job = SendChannelNotice::dispatch($n->id, 'sms')->afterCommit();
            $now = now('Asia/Colombo');
            if ($now->hour >= 21 || $now->hour < 7) {
                $job->delay(($now->hour >= 21 ? $now->copy()->addDay() : $now->copy())->setTime(7, 0));
            }
        }
        if ($values['notify.email.enabled'] && in_array($kind, $values['notify.email.kinds'], true)) {
            SendChannelNotice::dispatch($n->id, 'email')->afterCommit();
        }
    }

    /** @param list<string> $actorIds @param array<string, string|int|null> $data */
    public function notifyMany(array $actorIds, string $kind, array $data): void
    {
        foreach (array_unique($actorIds) as $id) {
            $this->notify($id, $kind, $data);
        }
    }

    /** @return array{items: Collection<int, Notification>, unread: int} */
    public function list(User $user, Actor $actor): array
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return ['items' => Notification::query()->where('actor_id', $actor->id)->latest('created_at')->limit(100)->get(),
            'unread' => Notification::query()->where('actor_id', $actor->id)->whereNull('read_at')->count()];
    }

    public function readAll(User $user, Actor $actor): int
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return Notification::query()->where('actor_id', $actor->id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function markRead(User $user, Actor $actor, string $id): void
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);
        Notification::query()->where('actor_id', $actor->id)->whereKey($id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /** Old read notifications are not needed (privacy by design). */
    public function purge(): int
    {
        return Notification::query()->whereNotNull('read_at')->where('created_at', '<', now()->subDays(90))->delete();
    }
}
