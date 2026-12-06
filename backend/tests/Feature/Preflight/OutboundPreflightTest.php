<?php

namespace Tests\Feature\Preflight;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OutboundPreflightTest extends TestCase
{
    use DatabaseMigrations;

    public function test_outbound_check_passes_when_endpoints_answer(): void
    {
        config(['ironworks.preflight.outbound_urls' => ['https://example.test/']]);
        Http::fake(['https://example.test/*' => Http::response('', 404)]); // any non-5xx answer proves the route works

        $this->artisan('ironworks:preflight --outbound')
            ->expectsOutputToContain('PASS  Outbound HTTPS https://example.test/')
            ->assertSuccessful();
    }

    public function test_outbound_check_fails_when_blocked(): void
    {
        config(['ironworks.preflight.outbound_urls' => ['https://blocked.test/']]);
        Http::fake(fn () => throw new ConnectionException('blocked'));

        $this->artisan('ironworks:preflight --outbound')
            ->expectsOutputToContain('FAIL  Outbound HTTPS https://blocked.test/')
            ->assertFailed();
    }
}
