<?php

namespace App\Domain\Notifications\Jobs;

use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\OwnerType;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\Device;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Notifications\Models\Notification;
use App\Infrastructure\Push\PushGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;

/**
 * Sends one in-app notification as a push to the phones of the people who may see that profile's notifications
 * (IW-104). The text is generic and localised to each phone ("You have a new message") — never names, amounts,
 * addresses or message text, because lock screens are visible to others. The data carries only the kind and ids.
 */
class SendPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /** Phones not seen for this many days are skipped. */
    public const DEVICE_DAYS = 90;

    public function __construct(public readonly string $notificationId) {}

    public function handle(PushGateway $push, ActorAccess $access): void
    {
        $n = Notification::query()->find($this->notificationId);
        if ($n === null || $n->read_at !== null || ! $push->enabled()) {
            return;
        }
        $actor = Actor::query()->find($n->actor_id);
        if ($actor === null) {
            return;
        }
        $failed = false;
        foreach ($this->devices($actor, $access) as $d) {
            $locale = in_array($d->locale, ['en', 'si', 'ta'], true) ? $d->locale : 'en';
            $key = Lang::has("push.{$n->kind}", $locale, false) ? "push.{$n->kind}" : 'push.default';
            $result = $push->send((string) $d->push_token, (string) __('push.title', [], $locale), (string) __($key, [], $locale),
                ['kind' => (string) $n->kind, 'notification_id' => $n->id, 'actor_id' => $n->actor_id]);
            if ($result === PushGateway::INVALID_TOKEN) {
                $d->forceFill(['push_token' => null, 'push_token_hash' => null])->save();
            } elseif ($result === PushGateway::FAILED) {
                $failed = true;
            }
        }
        if ($failed) {
            // Logged without the token or the person; the job is retried a limited number of times.
            Log::warning('push.failed', ['notification' => $n->id]);
            $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)] ?? 120);
        }
    }

    /** @return iterable<Device> */
    private function devices(Actor $actor, ActorAccess $access): iterable
    {
        if ($actor->owner_type === OwnerType::Individual) {
            $users = User::query()->whereKey($actor->user_id)->get();
        } else {
            $ids = Membership::query()->where('organization_id', $actor->organization_id)->where('status', Membership::STATUS_ACTIVE)->pluck('user_id');
            $users = User::query()->whereIn('id', $ids)->get()->filter(fn (User $u) => $access->can($u, $actor, OrgAbility::ViewActivity));
        }
        $users = $users->filter(fn (User $u) => $u->isActive());

        // Only phones that are still signed in: a signed-out phone receives nothing.
        return Device::query()->whereIn('user_id', $users->pluck('id'))->whereNotNull('push_token')
            ->where('last_seen_at', '>=', now()->subDays(self::DEVICE_DAYS))
            ->whereIn('id', AuthSession::query()->whereNull('revoked_at')->whereNotNull('device_id')->select('device_id'))->get();
    }
}
