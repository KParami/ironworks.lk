<?php

namespace Tests\Feature\Preflight;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

/** IW-008: the preflight that deploy.sh runs stops a production deploy that is not safe to open. */
class LaunchPreflightTest extends TestCase
{
    use DatabaseMigrations;

    protected function tearDown(): void
    {
        $this->app['env'] = 'testing'; // so the database clean-up does not ask "are you sure?" as in production
        parent::tearDown();
    }

    private function as(string $env, array $config): void
    {
        $this->app['env'] = $env;
        config(array_merge(['app.debug' => false, 'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'app.url' => 'https://ironworks.lk',
            'ironworks.security.lookup_key' => str_repeat('a', 64), 'ironworks.otp.test_code' => null, 'session.secure' => true,
            'mail.default' => 'smtp', 'ironworks.sms.driver' => 'notifylk', 'ironworks.files.scanner' => 'null', 'ironworks.push.driver' => 'null',
            'queue.default' => 'database'], $config));
    }

    public function test_production_without_sms_or_with_the_test_code_is_refused(): void
    {
        $this->as('production', ['ironworks.sms.driver' => 'null', 'ironworks.otp.test_code' => '123456', 'app.url' => 'http://ironworks.lk']);
        $this->artisan('ironworks:preflight')
            ->expectsOutputToContain('FAIL  Real SMS provider configured')
            ->expectsOutputToContain('FAIL  Test sign-in code switched off')
            ->expectsOutputToContain('FAIL  Site address uses https')
            ->assertFailed();
    }

    public function test_a_safe_production_setup_passes_and_a_missing_scanner_is_only_a_warning(): void
    {
        $this->as('production', []);
        $this->artisan('ironworks:preflight')
            ->expectsOutputToContain('WARN  Upload malware scanner configured (OD-12)')
            ->expectsOutputToContain('PASS  Test sign-in code switched off')
            ->assertSuccessful();
    }

    public function test_staging_may_run_without_sms_or_email(): void
    {
        $this->as('staging', ['ironworks.sms.driver' => 'null', 'mail.default' => 'log']);
        $this->artisan('ironworks:preflight')
            ->expectsOutputToContain('WARN  Real SMS provider configured')
            ->expectsOutputToContain('WARN  Email sending configured')
            ->assertSuccessful();
    }

    public function test_a_firebase_key_must_be_readable_when_push_is_on(): void
    {
        $this->as('production', ['ironworks.push.driver' => 'fcm', 'ironworks.push.fcm_credentials' => '/nonexistent/fcm.json']);
        $this->artisan('ironworks:preflight')->expectsOutputToContain('FAIL  Push notifications')->assertFailed();
    }
}
