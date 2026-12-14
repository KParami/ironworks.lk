<?php

namespace Tests\Feature\Auth;

use App\Infrastructure\Sms\NotifyLkSmsGateway;
use App\Infrastructure\Sms\NullSmsGateway;
use App\Infrastructure\Sms\SmsGateway;
use App\Infrastructure\Sms\SmsUnavailable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

/** IW-105: Notify.lk adapter (provider not chosen yet). No network: every call is answered by a fake. */
class NotifyLkSmsTest extends TestCase
{
    private function gateway(): NotifyLkSmsGateway
    {
        return new NotifyLkSmsGateway('12345', 'test-key-not-real', 'NotifyDEMO');
    }

    public function test_off_by_default_and_refuses_to_start_without_credentials(): void
    {
        $this->assertInstanceOf(NullSmsGateway::class, app(SmsGateway::class));
        config(['ironworks.sms.driver' => 'notifylk', 'ironworks.sms.notifylk.api_key' => '']);
        $this->app->forgetInstance(SmsGateway::class);
        $this->expectException(InvalidArgumentException::class);
        app(SmsGateway::class);
    }

    public function test_sends_by_post_with_unicode_for_sinhala_and_tamil(): void
    {
        Http::fake([NotifyLkSmsGateway::ENDPOINT => Http::response(['status' => 'success', 'data' => 'Sent'])]);
        $this->gateway()->send('+94700000001', 'Your IRONWORKS.LK code is 123456');
        $this->gateway()->send('+94700000002', 'ඔබේ කේතය 123456');
        Http::assertSentCount(2);
        $sent = Http::recorded()->map(fn ($pair) => $pair[0]);
        $first = $sent[0];
        /** @var Request $first */
        $this->assertSame('POST', $first->method());
        $this->assertSame(NotifyLkSmsGateway::ENDPOINT, $first->url());   // no key in the URL
        $this->assertSame('94700000001', $first['to']);
        $this->assertArrayNotHasKey('type', $first->data());
        $this->assertSame('unicode', $sent[1]['type']);
    }

    public function test_failures_never_reveal_the_key_or_number(): void
    {
        Http::fake([NotifyLkSmsGateway::ENDPOINT => Http::sequence()
            ->push(['status' => 'error', 'errors' => ['api_key' => 'invalid']], 200)
            ->push('Server error', 500)]);
        foreach ([1, 2] as $i) {
            try {
                $this->gateway()->send('+94700000003', 'Code 123456');
                $this->fail('expected SmsUnavailable');
            } catch (SmsUnavailable $e) {
                $this->assertStringNotContainsString('test-key-not-real', $e->getMessage());
                $this->assertStringNotContainsString('700000003', $e->getMessage());
            }
        }
        // Foreign numbers are refused before any call.
        $this->expectException(SmsUnavailable::class);
        $this->gateway()->send('+447700900123', 'Code 123456');
    }
}
