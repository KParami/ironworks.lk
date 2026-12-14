<?php

namespace Tests\Feature\Notifications;

use App\Domain\Config\Support\ConfigRegistry;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Jobs\SendChannelNotice;
use App\Domain\Notifications\Mail\NotificationMail;
use App\Domain\Notifications\Mail\VerifyEmailMail;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use App\Infrastructure\Sms\SmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-106: SMS and email as notification channels — chosen in Settings, switchable per person, generic texts, email only after its link. */
class NotificationChannelsTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private const ADMIN = 'http://admin.localhost';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00', 'Asia/Colombo'));
        config(['ironworks.sms.driver' => 'fake', 'queue.default' => 'sync', 'ironworks.otp.test_code' => '246810']);
        $this->app->forgetInstance(SmsGateway::class);
    }

    private function sent(): array
    {
        return app(SmsGateway::class)->sent;
    }

    private function deliveries(): array
    {
        return DB::table('notification_deliveries')->orderBy('created_at')->get(['channel', 'kind', 'status', 'reason'])
            ->map(fn ($r) => "{$r->channel}:{$r->kind}:{$r->status}".($r->reason ? ":{$r->reason}" : ''))->all();
    }

    public function test_off_by_default(): void
    {
        Queue::fake();
        $u = $this->person('+94700009101');
        app(NotificationService::class)->notify($u->personalActor->id, 'new_message', []);
        Queue::assertNotPushed(SendChannelNotice::class);
    }

    public function test_sms_only_for_ticked_kinds_generic_localised_and_limited(): void
    {
        $this->publishConfig(['notify.sms.enabled' => true, 'notify.sms.kinds' => ['new_message', 'rental_update'], 'notify.sms.daily_cap' => 2]);
        $u = $this->person('+94700009111');
        $u->forceFill(['preferred_locale' => 'si'])->save();
        $other = $this->person('+94700009112');
        $n = app(NotificationService::class);

        $n->notify($u->personalActor->id, 'new_message', ['preview' => 'Nimal: pay 50,000 at 12 Galle Road']);
        $this->assertSame([['to' => '+94700009111', 'message' => 'IRONWORKS.LK: '.__('push.new_message', [], 'si')]], $this->sent());
        $n->notify($u->personalActor->id, 'new_review', []);            // not ticked
        $this->assertCount(1, $this->sent());

        // Turned off by the person: recorded, not sent.
        $this->patchJson('/api/v1/me/notification-channels', ['sms' => false], $this->as($other))->assertOk()->assertJsonPath('notify_sms', false);
        $n->notify($other->personalActor->id, 'rental_update', []);
        $this->assertCount(1, $this->sent());

        // Daily limit (2 sent per day across the site).
        $n->notify($u->personalActor->id, 'rental_update', []);
        $n->notify($u->personalActor->id, 'new_message', []);
        $this->assertCount(2, $this->sent());
        $this->assertSame(['sms:new_message:sent', 'sms:rental_update:skipped:turned_off', 'sms:rental_update:sent', 'sms:new_message:skipped:daily_cap'], $this->deliveries());
        $this->assertStringNotContainsString('Nimal', json_encode($this->sent()));

        // Next day the limit starts again; no SMS provider configured → recorded, nothing sent.
        $this->travel(1)->days();
        config(['ironworks.sms.driver' => 'null']);
        $n->notify($u->personalActor->id, 'new_message', []);
        $this->assertSame('sms:new_message:skipped:not_configured', $this->deliveries()[4]);
    }

    public function test_sms_waits_for_morning_during_quiet_hours(): void
    {
        Queue::fake();
        $this->publishConfig(['notify.sms.enabled' => true, 'notify.sms.kinds' => ['new_message']]);
        $u = $this->person('+94700009121');
        $this->travelTo(Carbon::parse('2027-03-01 22:30', 'Asia/Colombo'));
        app(NotificationService::class)->notify($u->personalActor->id, 'new_message', []);
        Queue::assertPushed(SendChannelNotice::class, fn ($job) => $job->channel === 'sms'
            && Carbon::parse($job->delay)->setTimezone('Asia/Colombo')->format('Y-m-d H:i') === '2027-03-02 07:00');
    }

    public function test_email_is_used_only_after_its_link_and_can_be_stopped(): void
    {
        Mail::fake();
        $this->publishConfig(['notify.email.enabled' => true, 'notify.email.kinds' => ['new_message']]);
        $u = $this->person('+94700009131');
        $x = $this->person('+94700009132');
        $n = app(NotificationService::class);

        $this->putJson('/api/v1/me/email', ['email' => 'not-an-email'], $this->as($u))->assertStatus(422);
        $this->putJson('/api/v1/me/email', ['email' => 'Nimal@Example.test'], $this->as($u))->assertStatus(202)
            ->assertJsonPath('email', null)->assertJsonPath('email_pending', 'nimal@example.test');
        $link = null;
        Mail::assertSent(VerifyEmailMail::class, function (VerifyEmailMail $m) use (&$link) {
            $link = $m->link;

            return $m->hasTo('nimal@example.test');
        });
        // Not verified yet: no notification email.
        $n->notify($u->personalActor->id, 'new_message', []);
        Mail::assertNotSent(NotificationMail::class);
        $this->assertSame(['email:new_message:skipped:no_email'], $this->deliveries());

        $token = (string) str($link)->after('token=');
        $this->get(self::SITE.'/email/verify?token=wrong')->assertOk()->assertSee(__('errors.email.link_invalid'));
        $this->get(self::SITE.'/email/verify?token='.$token)->assertOk()->assertSee(__('site.email_verified'));
        $this->get(self::SITE.'/email/verify?token='.$token)->assertSee(__('errors.email.link_invalid'));   // one-time
        $this->getJson('/api/v1/me', $this->as($u))->assertJsonPath('email', 'nimal@example.test')->assertJsonPath('notify_email', true);
        $this->assertArrayNotHasKey('email_token_hash', $u->fresh()->toArray());

        // Someone else cannot take the address.
        $this->putJson('/api/v1/me/email', ['email' => 'nimal@example.test'], $this->as($x))->assertStatus(202);
        Mail::assertSent(VerifyEmailMail::class, function (VerifyEmailMail $m) use (&$link) {
            $link = $m->link;

            return $m->hasTo('nimal@example.test');
        });
        $this->get(self::SITE.'/email/verify?token='.str($link)->after('token='))->assertSee(__('errors.email.in_use'));
        $this->assertNull($x->fresh()->email);

        // Expired link.
        $this->putJson('/api/v1/me/email', ['email' => 'second@example.test'], $this->as($x))->assertStatus(202);
        $this->travel(25)->hours();
        $this->get(self::SITE.'/email/verify?token='.str($link)->after('token='))->assertSee(__('errors.email.link_invalid'));

        // Verified: generic notification email with a stop link that works only when signed.
        $n->notify($u->personalActor->id, 'new_message', ['preview' => 'Nimal: pay 50,000']);
        $mail = null;
        Mail::assertSent(NotificationMail::class, function (NotificationMail $m) use (&$mail) {
            $mail = $m;

            return $m->hasTo('nimal@example.test');
        });
        $this->assertSame('IRONWORKS.LK: '.__('push.new_message', [], 'en'), $mail->line);
        $body = $mail->render();
        $this->assertStringNotContainsString('50,000', $body);
        $stop = (string) str($body)->match('#https?://\S+/email/stop/\S+#');
        $this->get(self::SITE.'/email/stop/'.$u->id)->assertForbidden();
        $this->get($stop)->assertOk()->assertSee(__('site.email_stopped'));
        $this->assertFalse($u->fresh()->notify_email);
        $n->notify($u->personalActor->id, 'new_message', []);
        Mail::assertSentCount(4);   // 3 link emails + 1 notification; nothing after stopping
        $this->assertContains('email:new_message:skipped:turned_off', $this->deliveries());

        // Removing the address.
        $this->putJson('/api/v1/me/email', ['email' => null], $this->as($u))->assertStatus(202)->assertJsonPath('email', null);
    }

    public function test_website_account_controls_in_three_languages(): void
    {
        Mail::fake();
        $this->post(self::SITE.'/sign-in', ['phone' => '+94700009141']);
        $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/account?lang={$l}")->assertOk()->assertSee(__('site.notify_title', [], $l))->assertSee(__('site.notify_by_sms', [], $l));
        }
        $this->post(self::SITE.'/account/email', ['email' => 'kamal@example.test'])->assertRedirect(route('site.account'));
        Mail::assertSent(VerifyEmailMail::class);
        $this->get(self::SITE.'/account?lang=en')->assertSee('kamal@example.test');
        $this->post(self::SITE.'/account/notifications', ['email' => '1'])->assertRedirect();
        $u = User::query()->whereNotNull('pending_email')->sole();
        $this->assertFalse($u->notify_sms);
        $this->assertTrue($u->notify_email);
        $this->post(self::SITE.'/sign-out');
        $this->post(self::SITE.'/account/notifications', ['sms' => '1'])->assertRedirect();
        $this->assertFalse($u->fresh()->notify_sms);
    }

    public function test_admin_overview_and_test_send(): void
    {
        $this->publishConfig(['notify.sms.enabled' => true, 'notify.sms.kinds' => ['new_message']]);
        $u = $this->person('+94700009151');
        app(NotificationService::class)->notify($u->personalActor->id, 'new_message', []);
        $staff = function (string $email, array $roles): StaffUser {
            $s = app(StaffAccountService::class)->create($email, 'Test', implode('-', ['Correct', 'Horse', '42', 'battery']), $roles);
            $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

            return $s->fresh();
        };
        $as = function (StaffUser $s, bool $stepUp = true) {
            $now = now()->getTimestamp();

            return $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $stepUp ? $now : 0]);
        };
        $editor = $staff('editor@example.test', [StaffRole::ContentEditor]);
        $publisher = $staff('publisher@example.test', [StaffRole::Publisher]);
        $verifier = $staff('verifier@example.test', [StaffRole::Verifier]);

        $page = $as($editor)->get(self::ADMIN.'/notifications')->assertOk()->assertSee(__('admin.notifications.today', ['n' => 1, 'cap' => 200]))
            ->assertSee(__('admin.notify.kinds.new_message'))->assertDontSee(__('admin.notifications.send_test'))->getContent();
        $this->assertStringNotContainsString('+94700009151', $page);
        $as($verifier)->get(self::ADMIN.'/notifications')->assertForbidden();
        $as($editor)->post(self::ADMIN.'/notifications/test', ['channel' => 'sms', 'to' => '+94700009152'])->assertForbidden();
        $as($publisher, false)->post(self::ADMIN.'/notifications/test', ['channel' => 'sms', 'to' => '+94700009152'])->assertRedirect();
        $this->assertCount(1, $this->sent());   // step-up needed: nothing sent
        $as($publisher)->post(self::ADMIN.'/notifications/test', ['channel' => 'sms', 'to' => '0771234567'])->assertSessionHasErrors('to');
        $as($publisher)->post(self::ADMIN.'/notifications/test', ['channel' => 'sms', 'to' => '+94700009152'])->assertSessionHas('status');
        $this->assertSame(['to' => '+94700009152', 'message' => 'IRONWORKS.LK test message.'], $this->sent()[1]);
        $this->assertDatabaseHas('audit_events', ['action' => 'notifications.test_sent']);
    }

    public function test_kinds_setting_rejects_unknown_kinds(): void
    {
        $this->assertSame(['ok' => false, 'error' => 'kinds'], ConfigRegistry::all()['notify.sms.kinds']->validate(['new_message', 'free_money']));
        $this->assertSame(['new_message', 'rental_update'], ConfigRegistry::all()['notify.sms.kinds']->validate(['rental_update', 'new_message'])['value']);
        $this->assertFalse(ConfigRegistry::all()['notify.sms.sender_id']->validate('<b>x</b>')['ok']);
        $this->assertTrue(ConfigRegistry::all()['notify.sms.sender_id']->validate('IRONWORKS')['ok']);
    }
}
