<?php

namespace Tests\Feature\Auth;

use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\OtpChallenge;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\PhoneHasher;
use App\Infrastructure\Sms\FakeSmsGateway;
use App\Infrastructure\Sms\SmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** OTP sign-in (FR-ID-01, SEC-01, SEC-06, SEC-07, QA-01). */
class OtpLoginTest extends TestCase
{
    use RefreshDatabase;

    private const DEVICE = ['platform' => 'android', 'app_version' => '0.1.0', 'locale' => 'en'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ironworks.otp.test_code' => '246810']);
    }

    private function requestCode(string $phone, array $headers = []): TestResponse
    {
        return $this->postJson('/api/v1/auth/otp/request', ['phone' => $phone], $headers);
    }

    private function signIn(string $phone): array
    {
        $challenge = $this->requestCode($phone)->assertStatus(202)->json('challenge_id');

        return $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $challenge, 'code' => '246810', 'device' => self::DEVICE])
            ->assertOk()->json();
    }

    public function test_full_sign_in_creates_account_session_and_tokens(): void
    {
        $tokens = $this->signIn('0700000401');

        $this->assertStringStartsWith('iwa_', $tokens['access_token']);
        $this->assertStringStartsWith('iwr_', $tokens['refresh_token']);
        $this->assertSame('Bearer', $tokens['token_type']);
        $this->assertSame(900, $tokens['expires_in']);
        $this->assertTrue($tokens['is_new_user']);
        $this->assertSame(1, User::count());
        $this->assertSame(1, AuthSession::count());

        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$tokens['access_token']])
            ->assertOk()
            ->assertJsonPath('phone_masked', '+9470*****01')
            ->assertJsonPath('actors.0.roles.0.role', 'CUSTOMER')
            ->assertJsonMissingPath('phone_e164');
    }

    public function test_second_sign_in_reuses_the_account(): void
    {
        $this->signIn('0700000402');
        $this->travel(2)->minutes();
        $again = $this->signIn('+94 70 000 0402');

        $this->assertFalse($again['is_new_user']);
        $this->assertSame(1, User::count());
        $this->assertSame(2, AuthSession::count());
    }

    public function test_tokens_and_codes_are_never_stored_in_plain_text(): void
    {
        $tokens = $this->signIn('0700000403');

        $dump = json_encode([
            DB::table('otp_challenges')->get(), DB::table('auth_access_tokens')->get(),
            DB::table('auth_refresh_tokens')->get(), DB::table('users')->get(),
        ]);
        foreach (['246810', $tokens['access_token'], $tokens['refresh_token'], '700000403'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
    }

    public function test_codes_and_tokens_never_appear_in_logs(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function ($e) use (&$logged) {
            $logged[] = $e->message.json_encode($e->context);
        });

        $tokens = $this->signIn('0700000404');
        $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => 'x', 'code' => '000000', 'device' => self::DEVICE]);

        $all = implode("\n", $logged);
        foreach (['246810', $tokens['access_token'], $tokens['refresh_token'], '700000404'] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
    }

    public function test_wrong_code_counts_attempts_and_fifth_failure_ends_the_challenge(): void
    {
        $challenge = $this->requestCode('0700000405')->json('challenge_id');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $challenge, 'code' => '111111', 'device' => self::DEVICE])
                ->assertStatus(401)->assertJsonPath('error.code', 'auth.otp_invalid');
        }
        // Even the right code no longer works.
        $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $challenge, 'code' => '246810', 'device' => self::DEVICE])
            ->assertStatus(401);
        $this->assertSame(0, User::count());
    }

    public function test_code_works_only_once(): void
    {
        $challenge = $this->requestCode('0700000406')->json('challenge_id');
        $body = ['challenge_id' => $challenge, 'code' => '246810', 'device' => self::DEVICE];

        $this->postJson('/api/v1/auth/otp/verify', $body)->assertOk();
        $this->postJson('/api/v1/auth/otp/verify', $body)->assertStatus(401)->assertJsonPath('error.code', 'auth.otp_invalid');
    }

    public function test_expired_code_is_rejected(): void
    {
        $challenge = $this->requestCode('0700000407')->json('challenge_id');
        $this->travel(301)->seconds();

        $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $challenge, 'code' => '246810', 'device' => self::DEVICE])
            ->assertStatus(401);
    }

    public function test_unknown_or_malformed_challenge_gives_the_same_answer(): void
    {
        foreach (['not-a-uuid', '0190f5d6-0000-7000-8000-00000000abcd'] as $id) {
            $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $id, 'code' => '246810', 'device' => self::DEVICE])
                ->assertStatus(401)->assertJsonPath('error.code', 'auth.otp_invalid');
        }
    }

    public function test_request_answer_is_identical_for_new_and_existing_accounts(): void
    {
        $this->signIn('0700000408');
        $this->travel(2)->minutes();

        $existing = $this->requestCode('0700000408')->assertStatus(202)->json();
        $new = $this->requestCode('0700000409')->assertStatus(202)->json();

        $this->assertSame(array_keys($existing), array_keys($new));
        $this->assertSame($existing['expires_in'], $new['expires_in']);
    }

    public function test_resend_cooldown_and_hourly_limit_per_number(): void
    {
        $this->requestCode('0700000410')->assertStatus(202);
        $this->requestCode('0700000410')->assertStatus(429)->assertJsonPath('error.code', 'rate_limited')->assertHeader('Retry-After');

        for ($i = 0; $i < 4; $i++) {
            $this->travel(61)->seconds();
            $this->requestCode('0700000410')->assertStatus(202);
        }
        $this->travel(61)->seconds();
        $this->requestCode('0700000410')->assertStatus(429); // 6th within the hour
    }

    public function test_limit_per_network_address(): void
    {
        config(['ironworks.otp.per_ip_per_hour' => 3]);
        foreach (['0700000411', '0700000412', '0700000413'] as $n) {
            $this->requestCode($n)->assertStatus(202);
        }
        $this->requestCode('0700000414')->assertStatus(429);
    }

    public function test_invalid_phone_is_a_validation_error(): void
    {
        $this->requestCode('0112345678')->assertStatus(422)->assertJsonPath('error.code', 'phone.invalid');
        $this->postJson('/api/v1/auth/otp/request', [])->assertStatus(422)->assertJsonPath('error.code', 'validation.failed');
    }

    public function test_outside_production_only_reserved_test_numbers_are_accepted(): void
    {
        config(['ironworks.otp.reserved_pattern' => '/^\\+947000000\\d{2}$/']); // 0700000520 plays a "real" number
        $this->requestCode('0700000520')->assertStatus(422)->assertJsonPath('error.code', 'otp.test_numbers_only');
    }

    public function test_reserved_numbers_never_trigger_an_sms(): void
    {
        config(['ironworks.sms.driver' => 'fake']);
        $this->app->forgetInstance(SmsGateway::class);
        $sms = app(SmsGateway::class);

        $this->requestCode('0700000415')->assertStatus(202);

        $this->assertInstanceOf(FakeSmsGateway::class, $sms);
        $this->assertSame([], $sms->sent);
        $this->assertFalse(OtpChallenge::sole()->sms_sent);
    }

    public function test_closed_accounts_cannot_sign_in(): void
    {
        User::factory()->create(['phone_e164' => '+94700000416', 'phone_hash' => PhoneHasher::hash('+94700000416'), 'status' => 'deleted']);
        $challenge = $this->requestCode('0700000416')->json('challenge_id');

        $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $challenge, 'code' => '246810', 'device' => self::DEVICE])
            ->assertForbidden()->assertJsonPath('error.code', 'account.closed');
    }

    public function test_suspended_accounts_can_sign_in_to_see_obligations(): void
    {
        User::factory()->create(['phone_e164' => '+94700000417', 'phone_hash' => PhoneHasher::hash('+94700000417'), 'status' => 'suspended']);

        $tokens = $this->signIn('0700000417');
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$tokens['access_token']])->assertOk()->assertJsonPath('status', 'suspended');
        $this->patchJson('/api/v1/me', ['display_name' => 'Nimal'], ['Authorization' => 'Bearer '.$tokens['access_token']])
            ->assertForbidden()->assertJsonPath('error.code', 'account.suspended');
    }

    public function test_sinhala_and_tamil_error_messages(): void
    {
        $si = $this->requestCode('0112345678', ['Accept-Language' => 'si'])->json('error.message');
        $ta = $this->requestCode('0112345678', ['Accept-Language' => 'ta'])->json('error.message');

        $this->assertSame(__('errors.phone.invalid', [], 'si'), $si);
        $this->assertSame(__('errors.phone.invalid', [], 'ta'), $ta);
    }
}
