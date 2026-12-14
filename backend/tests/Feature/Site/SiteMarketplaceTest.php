<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Jobs\Models\ServiceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-050v: mega menu with the main service families, marketplace home, services page, customer dashboard. */
class SiteMarketplaceTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ironworks.otp.test_code' => '246810']);
        Category::query()->update(['enabled' => true]);
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
    }

    public function test_mega_menu_and_services_page_show_only_the_main_service_families(): void
    {
        $service = Category::query()->where('code', 'C')->sole()->title;
        $material = Category::query()->where('code', 'I')->sole()->title;
        foreach (['en', 'si', 'ta'] as $l) {
            $home = $this->get(self::SITE."/?lang={$l}")->assertOk()->assertSee('id="mega-menu"', false)->assertSee(__('site.mega_all', [], $l))
                ->assertSee($service[$l])->assertSee('/providers?category=B.03', false)->assertSee('id="nav-post"', false);
            $this->assertStringNotContainsString('/providers?category=I', $home->getContent());
            $this->get(self::SITE."/services?lang={$l}")->assertOk()->assertSee($service[$l])->assertDontSee($material[$l]);
        }
        // Signed out, "Post a job" leads to sign-in; no inline event handlers (strict CSP).
        $html = $this->get(self::SITE.'/?lang=en')->getContent();
        $this->assertMatchesRegularExpression('#href="[^"]*/sign-in" id="nav-post"#', $html);
        $this->assertDoesNotMatchRegularExpression('/\son(click|submit|load|mouseover)=/i', $html);
    }

    public function test_home_shows_our_own_notices_when_no_advert_is_live_never_labelled_sponsored(): void
    {
        $html = $this->get(self::SITE.'/?lang=en')->assertOk()->assertSee(__('site.home_house1_t', [], 'en'))->getContent();
        $this->assertStringNotContainsString('class="sponsored"', $html);
    }

    public function test_dashboard_counts_only_the_signed_in_persons_own_records(): void
    {
        $me = $this->person('+94700003101');
        $other = $this->person('+94700003102');
        foreach ([[$me, 2], [$other, 3]] as [$u, $n]) {
            for ($i = 0; $i < $n; $i++) {
                $this->postJson('/api/v1/requests', ['category' => 'C.12', 'title' => 'Sliding gate '.$i, 'description' => 'Need a 12 ft sliding gate, powder coated black.',
                    'district' => 'LK-12', 'area' => 'Kiribathgoda', 'timing' => 'this_month'], $this->as($u, true) + ['X-Actor-Id' => $u->personalActor->id])->assertCreated();
            }
        }
        $this->assertSame(5, ServiceRequest::query()->count());
        $this->get(self::SITE.'/account')->assertRedirect();
        $this->signIn('+94700003101');
        foreach (['en', 'si', 'ta'] as $l) {
            $page = $this->get(self::SITE."/account?lang={$l}")->assertOk()->assertSee(__('site.dash_overview', [], $l))->assertSee('id="notify-channels"', false);
            $this->assertMatchesRegularExpression('#id="dstat-requests".*?<strong>2</strong>#s', $page->getContent());
        }
    }
}
