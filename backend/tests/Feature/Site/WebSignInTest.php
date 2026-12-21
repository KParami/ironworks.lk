<?php

namespace Tests\Feature\Site;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdPlacement;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Identity\Support\PhoneHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-050 part 1: website in en/si/ta and sign-in with an SMS code for people without the app. */
class WebSignInTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ironworks.otp.test_code' => '246810']);
    }

    private function signIn(string $phone = '+94700000970'): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone])->assertRedirect(self::SITE.'/sign-in/code');
        $this->get(self::SITE.'/sign-in/code')->assertOk()->assertSee($phone);
        // IW-147: Home first; back to the page asked for when sign-in was needed (intended URL).
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertContains($r->headers->get('Location'), [route('site.home'), self::SITE.'/account']);
    }

    public function test_sign_in_from_the_sign_in_page_lands_on_home_not_the_account_menus(): void
    {
        config(['ironworks.otp.test_code' => '246810']);
        $this->post(self::SITE.'/sign-in', ['phone' => '+94700000971'])->assertRedirect(self::SITE.'/sign-in/code');
        $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect(route('site.home'));
        $this->get(self::SITE.'/sign-in')->assertRedirect(route('site.home')); // already signed in
        $this->get(self::SITE.'/')->assertOk()->assertSee(route('site.account'), false); // My account stays one tap away
    }

    public function test_home_page_in_three_languages_with_strict_headers_and_no_personal_data(): void
    {
        $this->get(self::SITE.'/')->assertOk()->assertSee(__('site.hero_title', [], 'en'))
            ->assertHeader('Content-Language', 'en')->assertHeader('X-Frame-Options', 'DENY');
        $csp = (string) $this->get(self::SITE.'/')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'none'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        // Choosing a language changes the whole page and is remembered on the next page.
        $this->get(self::SITE.'/?lang=si')->assertOk()->assertSee(__('site.hero_title', [], 'si'))->assertHeader('Content-Language', 'si');
        $this->get(self::SITE.'/sign-in')->assertOk()->assertSee(__('site.sign_in_intro', [], 'si'));
        $this->get(self::SITE.'/?lang=ta')->assertSee(__('site.hero_title', [], 'ta'));
        // Company details come from Settings; bank details never appear in public.
        $this->publishConfig(['company.legal_name' => 'Example Platform (Pvt) Ltd', 'billing.bank_account_number' => '0001112223']);
        $page = $this->get(self::SITE.'/?lang=en')->assertSee('Example Platform (Pvt) Ltd');
        $this->assertStringNotContainsString('0001112223', (string) $page->getContent());
    }

    public function test_person_without_the_app_signs_in_and_uses_the_same_account(): void
    {
        $this->get(self::SITE.'/account')->assertRedirect(self::SITE.'/sign-in');
        $this->signIn();
        $user = User::query()->where('phone_hash', PhoneHasher::hash('+94700000970'))->sole();
        $session = AuthSession::query()->where('user_id', $user->id)->sole();
        $this->assertSame('web', $session->device->platform);
        $this->get(self::SITE.'/account')->assertOk()->assertSee($user->maskedPhone())->assertDontSee('+94700000970')
            ->assertHeader('Cache-Control', 'no-store, private');

        // Name and language are saved on the account and the page switches language at once.
        $this->post(self::SITE.'/account', ['display_name' => 'Kamal', 'preferred_locale' => 'si'])->assertRedirect(self::SITE.'/account');
        $this->get(self::SITE.'/account')->assertSee(__('site.hello', ['name' => 'Kamal'], 'si'));
        $this->assertSame('si', $user->fresh()->preferred_locale);
        $this->post(self::SITE.'/account', ['display_name' => '<script>', 'preferred_locale' => 'en'])->assertSessionHasErrors('display_name');

        // The app sees the website session and can sign it out.
        $sessions = $this->getJson('/api/v1/me/sessions', $this->as($user))->assertOk()->json('data');
        $this->assertContains('web', array_column($sessions, 'platform'));
        app(TokenService::class)->revokeSession($session->fresh(), 'logout');
        $this->get(self::SITE.'/account')->assertRedirect(self::SITE.'/sign-in');
    }

    public function test_wrong_code_and_numbers_outside_the_test_range_are_refused(): void
    {
        // Narrow the reserved range so a synthetic number plays a "real" one (no real number in the code base).
        config(['ironworks.otp.reserved_pattern' => '/^\\+947000009\\d{2}$/']);
        $this->post(self::SITE.'/sign-in', ['phone' => '0700000520'])->assertSessionHasErrors(['phone' => __('errors.otp.test_numbers_only')]);
        $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect(self::SITE.'/sign-in'); // no code requested
        $this->post(self::SITE.'/sign-in', ['phone' => '+94700000971'])->assertRedirect();
        $this->post(self::SITE.'/sign-in/code', ['code' => '000000'])->assertSessionHasErrors(['code' => __('errors.auth.otp_invalid')]);
        $this->post(self::SITE.'/sign-in/code', ['code' => 'abc'])->assertSessionHasErrors('code');
        $this->get(self::SITE.'/account')->assertRedirect(self::SITE.'/sign-in');
        $this->assertSame(0, AuthSession::query()->count());
    }

    public function test_sign_out_ends_the_session_everywhere_and_old_sessions_expire(): void
    {
        $this->signIn();
        $session = AuthSession::query()->sole();
        $this->post(self::SITE.'/sign-out')->assertRedirect(self::SITE);
        $this->assertNotNull($session->fresh()->revoked_at);
        $this->get(self::SITE.'/account')->assertRedirect(self::SITE.'/sign-in');

        // Idle longer than allowed → signed out on the next visit.
        $this->signIn('+94700000972');
        $idle = AuthSession::query()->whereNull('revoked_at')->sole();
        $idle->forceFill(['last_seen_at' => now()->subDays(15)])->saveQuietly();
        $this->get(self::SITE.'/account')->assertRedirect(self::SITE.'/sign-in');
        $this->assertNotNull($idle->fresh()->revoked_at);
    }

    public function test_closed_accounts_cannot_use_the_website_session(): void
    {
        $this->signIn();
        $user = User::query()->sole();
        $user->forceFill(['status' => 'deleted'])->saveQuietly();
        $this->get(self::SITE.'/account')->assertRedirect(self::SITE.'/sign-in');
    }

    public function test_live_website_advert_is_labelled_sponsored_and_its_link_is_counted(): void
    {
        $u = $this->person('+94700000973');
        $placement = AdPlacement::query()->where('code', 'home_banner_web')->sole();
        $c = new AdCampaign;
        $c->forceFill(['number' => 'AD-T-1', 'actor_id' => $u->personalActor->id, 'placement_id' => $placement->id, 'title' => 'T',
            'headline' => ['en' => 'Steel roofing deals', 'si' => '', 'ta' => ''], 'body' => ['en' => '', 'si' => '', 'ta' => ''],
            'link_url' => 'https://example.test/roof', 'districts' => [], 'start_on' => now('Asia/Colombo')->toDateString(), 'end_on' => now('Asia/Colombo')->addDays(3)->toDateString(),
            'price' => '100.00', 'status' => 'paid', 'creative_key' => 'ads/creatives/x.jpg', 'approved_at' => now(), 'paid_at' => now()])->save();
        $this->get(self::SITE.'/?lang=en')->assertOk()->assertSee('Steel roofing deals')->assertSee(__('site.sponsored', [], 'en'))->assertSee('/go/'.$c->id, false);
        $this->get(self::SITE.'/go/'.$c->id)->assertRedirect('https://example.test/roof');
        $this->assertSame([1, 1], [(int) DB::table('ad_daily_stats')->sum('impressions'), (int) DB::table('ad_daily_stats')->sum('clicks')]);
        // A campaign that is not live never redirects anywhere outside.
        $c->forceFill(['paused' => true])->save();
        $this->get(self::SITE.'/go/'.$c->id)->assertRedirect(self::SITE);
        $this->get(self::SITE.'/?lang=en')->assertDontSee('Steel roofing deals');
    }

    public function test_website_is_not_served_on_the_admin_host_and_maintenance_is_shown(): void
    {
        $this->get('http://admin.localhost/sign-in')->assertNotFound();
        $this->get('http://admin.localhost/account')->assertNotFound();
        $this->publishConfig(['maintenance.enabled' => true]);
        $this->get(self::SITE.'/')->assertStatus(503)->assertSee(__('site.maintenance_title', [], 'en'));
    }
}
