<?php

namespace App\Domain\Notifications\Jobs;

use App\Domain\Config\Services\ConfigService;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Mail\NotificationMail;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Notifications\Support\NotificationRecipients;
use App\Infrastructure\Sms\SmsGateway;
use App\Infrastructure\Sms\SmsUnavailable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * One notification by SMS or email (IW-106), to everyone who may see that profile's notifications and has not turned
 * the channel off. Texts are the same generic, localised lines as push — no names, amounts, addresses or message text.
 * Each attempt is recorded once per person and channel (no number, address or text), which also enforces the daily
 * SMS limit and makes retries safe.
 */
class SendChannelNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public readonly string $notificationId, public readonly string $channel) {}

    public function handle(ConfigService $config, SmsGateway $sms): void
    {
        $n = Notification::query()->find($this->notificationId);
        $values = $config->effectiveValues();
        if ($n === null || $n->read_at !== null || ! $values["notify.{$this->channel}.enabled"] || ! in_array($n->kind, $values["notify.{$this->channel}.kinds"], true)) {
            return;
        }
        $actor = Actor::query()->find($n->actor_id);
        if ($actor === null) {
            return;
        }
        foreach (NotificationRecipients::users($actor) as $user) {
            if (DB::table('notification_deliveries')->where(['notification_id' => $n->id, 'user_id' => $user->id, 'channel' => $this->channel])->exists()) {
                continue;   // already handled (retry)
            }
            [$status, $reason] = $this->channel === 'sms' ? $this->sms($n, $user, $sms, (int) $values['notify.sms.daily_cap']) : $this->email($n, $user);
            DB::table('notification_deliveries')->insertOrIgnore(['id' => (string) Str::uuid(), 'notification_id' => $n->id, 'user_id' => $user->id,
                'channel' => $this->channel, 'kind' => $n->kind, 'status' => $status, 'reason' => $reason, 'created_at' => now()]);
        }
    }

    public static function text(string $kind, string $locale): string
    {
        $key = Lang::has("push.{$kind}", $locale, false) ? "push.{$kind}" : 'push.default';

        return 'IRONWORKS.LK: '.__($key, [], $locale);
    }

    /** @return array{0: string, 1: ?string} */
    private function sms(Notification $n, User $user, SmsGateway $sms, int $cap): array
    {
        if (! $user->notify_sms) {
            return ['skipped', 'turned_off'];
        }
        if (config('ironworks.sms.driver', 'null') === 'null') {
            return ['skipped', 'not_configured'];
        }
        $since = now('Asia/Colombo')->startOfDay()->utc();
        if (DB::table('notification_deliveries')->where('channel', 'sms')->where('status', 'sent')->where('created_at', '>=', $since)->count() >= $cap) {
            return ['skipped', 'daily_cap'];
        }
        try {
            $sms->send((string) $user->phone_e164, self::text($n->kind, $user->preferred_locale));

            return ['sent', null];
        } catch (SmsUnavailable) {
            return ['failed', 'provider'];
        }
    }

    /** @return array{0: string, 1: ?string} */
    private function email(Notification $n, User $user): array
    {
        if ($user->email === null || $user->email_verified_at === null) {
            return ['skipped', 'no_email'];
        }
        if (! $user->notify_email) {
            return ['skipped', 'turned_off'];
        }
        if (app()->environment('production') && in_array(config('mail.default'), ['log', 'array', null], true)) {
            return ['skipped', 'not_configured'];
        }
        try {
            Mail::to($user->email)->locale($user->preferred_locale)->send(new NotificationMail(self::text($n->kind, $user->preferred_locale), $user));

            return ['sent', null];
        } catch (Throwable) {
            return ['failed', 'provider'];
        }
    }
}
