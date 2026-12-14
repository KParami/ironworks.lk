<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** IW-112: laptop demo data goes through the real API and never runs outside local/testing. */
class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_loads_demo_content_that_the_public_api_shows(): void
    {
        $this->artisan('ironworks:demo-data')->assertSuccessful();

        $this->getJson('/api/v1/providers?category=C.12&locale=en')->assertOk()->assertJsonPath('data.0.name', 'Demo Perera Steel Works');
        $this->assertGreaterThanOrEqual(6, count($this->getJson('/api/v1/materials')->assertOk()->json('data')));
        $this->assertGreaterThanOrEqual(4, count($this->getJson('/api/v1/rentals')->assertOk()->json('data')));
        $this->assertGreaterThanOrEqual(2, count($this->getJson('/api/v1/properties')->assertOk()->json('data')));
        $this->assertGreaterThanOrEqual(2, count($this->getJson('/api/v1/vacancies')->assertOk()->json('data')));
        // Public answers never carry an exact address or phone.
        $this->assertStringNotContainsString('Demo address', $this->getJson('/api/v1/properties')->getContent());
        $this->assertStringNotContainsString('+947000090', $this->getJson('/api/v1/providers?category=C.12&locale=en')->getContent());

        $users = User::query()->count();
        $this->artisan('ironworks:demo-data')->assertSuccessful()->expectsOutputToContain('already loaded');
        $this->assertSame($users, User::query()->count());
    }

    public function test_refuses_outside_a_laptop(): void
    {
        foreach (['production', 'staging'] as $env) {
            $this->app['env'] = $env;
            $this->artisan('ironworks:demo-data')->assertFailed();
        }
        $this->assertSame(0, User::query()->count());
    }
}
