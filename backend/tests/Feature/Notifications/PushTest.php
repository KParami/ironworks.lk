<?php

namespace Tests\Feature\Notifications;

use App\Domain\Identity\Models\Device;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccountService;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Notifications\Jobs\SendPush;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Notifications\Services\NotificationService;
use App\Infrastructure\Push\FakePushGateway;
use App\Infrastructure\Push\FcmPushGateway;
use App\Infrastructure\Push\NullPushGateway;
use App\Infrastructure\Push\PushGateway;
use App\Support\Security\Secrets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

/** IW-104: push notifications are off by default, generic on the lock screen, only to signed-in phones of people allowed to see them. */
class PushTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        FakePushGateway::$sent = [];
    }

    /** A phone signed in as this number (the OTP sign-in itself is covered by its own tests); returns [access token, user id]. */
    private function signIn(string $phone, string $locale = 'en', ?string $push = null): array
    {
        $user = app(AccountService::class)->findOrCreateByPhone($phone);
        $device = Device::create(['user_id' => $user->id, 'platform' => 'android', 'app_version' => '0.1.0', 'locale' => $locale, 'last_seen_at' => now()]
            + ($push === null ? [] : ['push_token' => $push, 'push_token_hash' => Secrets::keyedHash('push', $push)]));

        return [app(TokenService::class)->startSession($user, $device, null)['access_token'], $user->id];
    }

    private function actorOf(string $userId): string
    {
        return User::query()->findOrFail($userId)->personalActor->id;
    }

    private function usePush(string $driver): void
    {
        config(['ironworks.push.driver' => $driver]);
        $this->app->forgetInstance(PushGateway::class);
    }

    public function test_off_by_default_and_fake_only_in_tests(): void
    {
        Queue::fake();
        $this->assertInstanceOf(NullPushGateway::class, app(PushGateway::class));
        [, $uid] = $this->signIn('+94700009001', 'en', str_repeat('a', 40));
        $actor = $this->actorOf($uid);
        app(NotificationService::class)->notify($actor, 'new_message', ['key' => 'x']);
        Queue::assertNothingPushed();

        $this->app['env'] = 'production';
        $this->usePush('fake');
        $this->expectException(InvalidArgumentException::class);
        app(PushGateway::class);
    }

    public function test_fcm_selected_without_credentials_fails_closed(): void
    {
        config(['ironworks.push.fcm_project' => 'demo', 'ironworks.push.fcm_credentials' => '/nonexistent/key.json']);
        $this->usePush('fcm');
        $this->expectException(RuntimeException::class);
        app(PushGateway::class);
    }

    public function test_generic_localised_push_to_signed_in_phones_only(): void
    {
        [$token, $uid] = $this->signIn('+94700009011', 'si', 'tok-phone-a-'.str_repeat('a', 20));
        $this->signIn('+94700009011', 'en', 'dead-phone-b-'.str_repeat('b', 20));   // same person, uninstalled app
        $this->signIn('+94700009012', 'en', 'tok-other-'.str_repeat('c', 20));        // someone else
        $this->usePush('fake');
        config(['queue.default' => 'sync']);
        $actor = $this->actorOf($uid);

        app(NotificationService::class)->notify($actor, 'new_message', ['conversation' => 'c1', 'preview' => 'Nimal: pay 50,000 at 12 Galle Road']);
        $this->assertCount(1, FakePushGateway::$sent);
        $p = FakePushGateway::$sent[0];
        $this->assertSame('tok-phone-a-'.str_repeat('a', 20), $p['token']);
        $this->assertSame(__('push.new_message', [], 'si'), $p['body']);   // the phone's language, generic text
        $this->assertSame(['kind', 'notification_id', 'actor_id'], array_keys($p['data']));
        $this->assertStringNotContainsString('Nimal', json_encode($p));
        $this->assertStringNotContainsString('50,000', json_encode($p));
        // The uninstalled app's token is forgotten.
        $this->assertSame(1, Device::query()->where('user_id', $uid)->whereNotNull('push_token')->count());

        // Unknown kinds fall back to a generic text; read notifications are not pushed.
        FakePushGateway::$sent = [];
        $n = Notification::query()->latest('created_at')->first();
        $n->forceFill(['read_at' => now()])->save();
        (new SendPush($n->id))->handle(app(PushGateway::class), app(ActorAccess::class));
        $this->assertSame([], FakePushGateway::$sent);

        // Signed out: that phone receives nothing any more.
        $this->postJson('/api/v1/auth/logout', [], ['Authorization' => 'Bearer '.$token])->assertNoContent();
        app(NotificationService::class)->notify($actor, 'rental_update', []);
        $this->assertSame([], FakePushGateway::$sent);
    }

    public function test_app_updates_its_push_token(): void
    {
        [$token, $uid] = $this->signIn('+94700009021');
        [$other] = $this->signIn('+94700009022', 'en', 'tok-shared-'.str_repeat('d', 20));
        $h = ['Authorization' => 'Bearer '.$token];
        $this->putJson('/api/v1/me/push-token', ['token' => 'short'], $h)->assertStatus(422);
        $this->putJson('/api/v1/me/push-token', [], $h)->assertStatus(422);
        $this->putJson('/api/v1/me/push-token', ['token' => 'tok-new-'.str_repeat('e', 20)], $h)->assertNoContent();
        $d = Device::query()->where('user_id', $uid)->sole();
        $this->assertSame('tok-new-'.str_repeat('e', 20), $d->push_token);
        $this->assertArrayNotHasKey('push_token', $d->toArray());
        // The same install signing in as someone else takes the token with it; the old row loses it.
        $this->putJson('/api/v1/me/push-token', ['token' => 'tok-shared-'.str_repeat('d', 20)], $h)->assertNoContent();
        $this->assertSame(1, Device::query()->where('push_token_hash', $d->fresh()->push_token_hash)->count());
        $this->putJson('/api/v1/me/push-token', ['token' => null], $h)->assertNoContent();
        $this->assertNull($d->fresh()->push_token);
        $this->putJson('/api/v1/me/push-token', ['token' => 'tok-x-'.str_repeat('f', 20)])->assertUnauthorized();
        $this->assertNotNull($other);
    }

    public function test_fcm_adapter_signs_in_sends_and_spots_dead_tokens(): void
    {
        // A throwaway key made for this test only; no real Firebase project or network is used.
        $opts = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        // Windows PHP builds have no default openssl.cnf; use the one shipped next to php.exe when needed (IW-108).
        $cnf = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';
        if (PHP_OS_FAMILY === 'Windows' && getenv('OPENSSL_CONF') === false && is_file($cnf)) {
            $opts['config'] = $cnf;
        }
        $key = openssl_pkey_new($opts);
        $this->assertNotFalse($key, 'OpenSSL could not create a test key: '.openssl_error_string());
        openssl_pkey_export($key, $pem, null, isset($opts['config']) ? ['config' => $opts['config']] : []);
        $pub = openssl_pkey_get_details($key)['key'];
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/v1/projects/demo/messages:send' => Http::sequence()
                ->push(['name' => 'projects/demo/messages/1'])
                ->push(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                ->push(['error' => ['status' => 'UNAVAILABLE']], 503),
        ]);
        $fcm = new FcmPushGateway('demo', ['client_email' => 'push@demo.iam.gserviceaccount.com', 'private_key' => $pem]);
        $this->assertSame(PushGateway::SENT, $fcm->send('tok-1', 'IRONWORKS.LK', 'You have a new message.', ['kind' => 'new_message']));
        $this->assertSame(PushGateway::INVALID_TOKEN, $fcm->send('tok-2', 'IRONWORKS.LK', 'x', []));
        $this->assertSame(PushGateway::FAILED, $fcm->send('tok-3', 'IRONWORKS.LK', 'x', []));
        // One sign-in reused; the JWT is signed with the service-account key (RS256) for the messaging scope.
        $signIns = Http::recorded(fn ($r) => str_contains($r->url(), 'oauth2.googleapis.com'));
        $this->assertCount(1, $signIns);
        [$h, $c, $sig] = explode('.', $signIns[0][0]['assertion']);
        $dec = fn (string $x) => base64_decode(strtr($x, '-_', '+/'));
        $this->assertSame(1, openssl_verify($h.'.'.$c, $dec($sig), $pub, OPENSSL_ALGO_SHA256));
        $this->assertSame('https://www.googleapis.com/auth/firebase.messaging', json_decode($dec($c), true)['scope']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'messages:send') && $r->hasHeader('Authorization', 'Bearer ya29.test')
            && $r['message']['token'] === 'tok-1' && $r['message']['data'] === ['kind' => 'new_message']);
    }
}
