<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_reports_ok_without_revealing_server_details(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJsonStructure(['status', 'time'])
            ->assertJsonPath('status', 'ok')
            ->assertHeader('X-Request-Id');

        $body = $response->getContent();
        $this->assertStringNotContainsStringIgnoringCase('postgres', $body);
        $this->assertStringNotContainsStringIgnoringCase('php', $body);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $response->json('time'));
    }

    public function test_health_is_not_cacheable(): void
    {
        $this->getJson('/api/v1/health')->assertHeader('Cache-Control', 'no-store, private');
    }
}
