<?php

namespace Tests\Feature\Auth;

use App\Domain\Identity\Models\OtpChallenge;
use App\Domain\Identity\Services\OtpService;
use App\Infrastructure\Sms\FakeSmsGateway;
use App\Infrastructure\Sms\NullSmsGateway;
use App\Infrastructure\Sms\SmsGateway;
use App\Support\Api\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Production rules, exercised directly on the service with the environment switched to production.
 * (The fake SMS driver itself is forbidden in production; here it is injected only to observe sends.)
 */
class ProductionOtpTest extends TestCase
{
    use RefreshDatabase;

    private function service($sms): OtpService
    {
        return app()->make(OtpService::class, ['sms' => $sms]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['ironworks.security.lookup_key' => 'test-lookup-key-not-a-secret']);
        $this->app['env'] = 'production';
        // Treat only +947000000xx as "reserved" here, so +9470000005xx numbers play the part of real
        // customers without a real person's number ever appearing in the code (CLAUDE.md §5).
        config(['ironworks.otp.reserved_pattern' => '/^\\+947000000\\d{2}$/']);
    }

    protected function tearDown(): void
    {
        $this->app['env'] = 'testing';
        parent::tearDown();
    }

    public function test_real_number_gets_an_sms_with_a_random_code_not_the_test_code(): void
    {
        config(['ironworks.otp.test_code' => '246810']);
        $sms = new FakeSmsGateway;

        $this->service($sms)->request('0700000510', 'si', '203.0.113.5');

        $this->assertCount(1, $sms->sent);
        $this->assertSame('+94700000510', $sms->sent[0]['to']);
        $this->assertStringNotContainsString('246810', $sms->sent[0]['message']);
        $this->assertMatchesRegularExpression('/\d{6}/', $sms->sent[0]['message']);
        $this->assertStringContainsString('IRONWORKS.LK', $sms->sent[0]['message']);
    }

    public function test_reserved_test_numbers_are_silently_ignored_in_production(): void
    {
        $sms = new FakeSmsGateway;
        $out = $this->service($sms)->request('0700000001', 'en', '203.0.113.6');

        $this->assertArrayHasKey('challenge_id', $out); // looks normal
        $this->assertSame([], $sms->sent);              // but nothing is sent
        $this->assertFalse(OtpChallenge::sole()->sms_sent);
    }

    public function test_no_sms_provider_means_unavailable_not_silent_failure(): void
    {
        try {
            $this->service(new NullSmsGateway)->request('0700000511', 'en', '203.0.113.7');
            $this->fail('Expected otp.unavailable');
        } catch (DomainException $e) {
            $this->assertSame('otp.unavailable', $e->errorCode);
            $this->assertSame(503, $e->status);
        }
        $this->assertNotNull(OtpChallenge::sole()->consumed_at);
    }

    public function test_daily_sms_budget_stops_sending(): void
    {
        config(['ironworks.otp.daily_sms_cap' => 2]);
        $sms = new FakeSmsGateway;
        $svc = $this->service($sms);
        $svc->request('0700000512', 'en', '203.0.113.8');
        $svc->request('0700000513', 'en', '203.0.113.9');

        $this->expectExceptionObject(new DomainException('otp.unavailable', 503));
        $svc->request('0700000514', 'en', '203.0.113.10');
    }

    public function test_lookup_key_is_mandatory_in_production(): void
    {
        config(['ironworks.security.lookup_key' => '']);
        $this->expectException(\RuntimeException::class);
        $this->service(new FakeSmsGateway)->request('0700000515', 'en', null);
    }

    public function test_staging_follows_production_rules_not_mock_rules(): void
    {
        $this->app['env'] = 'staging';
        config(['ironworks.otp.test_code' => '246810']);
        $sms = new FakeSmsGateway;

        // Reserved number: silently ignored, exactly as in production.
        $this->service($sms)->request('0700000002', 'en', '203.0.113.11');
        $this->assertSame([], $sms->sent);
        // No provider configured: fails closed.
        $this->expectExceptionObject(new DomainException('otp.unavailable', 503));
        $this->service(new NullSmsGateway)->request('0700000516', 'en', '203.0.113.12');
    }

    public function test_fake_sms_driver_is_refused_in_staging(): void
    {
        $this->app['env'] = 'staging';
        config(['ironworks.sms.driver' => 'fake']);
        $this->app->forgetInstance(SmsGateway::class);

        $this->expectException(\InvalidArgumentException::class);
        app(SmsGateway::class);
    }

    public function test_fake_sms_driver_is_refused_in_production(): void
    {
        config(['ironworks.sms.driver' => 'fake']);
        $this->app->forgetInstance(SmsGateway::class);

        $this->expectException(\InvalidArgumentException::class);
        app(SmsGateway::class);
    }
}
