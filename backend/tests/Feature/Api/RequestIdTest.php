<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class RequestIdTest extends TestCase
{
    public function test_safe_client_request_id_is_echoed(): void
    {
        $this->getJson('/api/v1/health', ['X-Request-Id' => 'mobile-abc12345'])
            ->assertHeader('X-Request-Id', 'mobile-abc12345');
    }

    public function test_unsafe_client_request_id_is_replaced(): void
    {
        $response = $this->getJson('/api/v1/health', ['X-Request-Id' => "<script>alert(1)</script>\n"]);

        $id = $response->headers->get('X-Request-Id');
        $this->assertNotNull($id);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $id);
    }

    public function test_each_request_gets_a_new_id(): void
    {
        $a = $this->getJson('/api/v1/health')->headers->get('X-Request-Id');
        $b = $this->getJson('/api/v1/health')->headers->get('X-Request-Id');

        $this->assertNotSame($a, $b);
    }
}
