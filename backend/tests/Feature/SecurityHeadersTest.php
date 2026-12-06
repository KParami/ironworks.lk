<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_api_responses_carry_security_headers(): void
    {
        $this->getJson('/api/v1/health')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
            ->assertHeaderMissing('X-Powered-By');
    }

    public function test_web_pages_carry_security_headers(): void
    {
        $this->get('/')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_hsts_is_off_until_enabled(): void
    {
        $this->get('https://localhost/api/v1/health')->assertHeaderMissing('Strict-Transport-Security');

        config(['ironworks.security.hsts_enabled' => true]);
        $this->get('https://localhost/api/v1/health')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_content_language_follows_request(): void
    {
        $this->getJson('/api/v1/health', ['Accept-Language' => 'si'])->assertHeader('Content-Language', 'si');
        $this->getJson('/api/v1/health?lang=ta')->assertHeader('Content-Language', 'ta');
        $this->getJson('/api/v1/health', ['Accept-Language' => 'fr'])->assertHeader('Content-Language', 'en');
    }
}
