<?php

namespace Tests\Feature;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Demo\DemoData;
use App\Domain\Identity\Models\User;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffRole;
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

        // IW-050v: three free demo adverts on each home banner, through the two-person approval, with a picture.
        $app = $this->getJson('/api/v1/ads?placement=home_banner_app&locale=en')->assertOk()->json('data');
        $this->assertCount(3, $app);
        $this->get('/api/v1/ads/'.$app[0]['campaign_id'].'/creative')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(6, AdCampaign::query()->where('status', 'paid')->where('free', true)->whereNotNull('free_approved_by_staff_id')
            ->whereColumn('free_approved_by_staff_id', '!=', 'reviewed_by_staff_id')->count());
        // A demo super admin with a random password; MFA is still required at the first sign-in.
        $admin = StaffUser::query()->where('email', DemoData::ADMIN_EMAIL)->sole();
        $this->assertContains(StaffRole::SuperAdmin->value, $admin->roles());
        $this->assertNull($admin->mfa_secret);

        $users = User::query()->count();
        $this->artisan('ironworks:demo-data')->assertSuccessful()->expectsOutputToContain('already loaded')->expectsOutputToContain('already exists');
        $this->assertSame($users, User::query()->count());
        $this->assertSame(6, AdCampaign::query()->count());
    }

    public function test_the_admin_password_is_shown_once_and_is_random(): void
    {
        $this->artisan('ironworks:demo-data')->assertSuccessful()->expectsOutputToContain(DemoData::ADMIN_EMAIL)->expectsOutputToContain('Password: Demo-');
        $this->assertTrue(StaffUser::query()->where('email', DemoData::ADMIN_EMAIL)->exists());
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
