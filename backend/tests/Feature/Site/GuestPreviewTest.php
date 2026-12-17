<?php

namespace Tests\Feature\Site;

use App\Domain\Config\Services\ConfigService;
use App\Domain\Config\Support\ConfigRegistry;
use App\Support\GuestPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery;
use Tests\TestCase;

/** IW-124: visitors not signed in see a short, admin-controlled preview of each list. */
class GuestPreviewTest extends TestCase
{
    use RefreshDatabase;

    private function values(array $over): void
    {
        $real = app(ConfigService::class);
        $mock = Mockery::mock(ConfigService::class);
        $mock->shouldReceive('effectiveValues')->andReturnUsing(fn ($active = null) => array_merge($real->effectiveValues($active), $over));
        $mock->shouldReceive('active')->andReturnUsing(fn () => $real->active());
        $this->app->instance(ConfigService::class, $mock);
    }

    private function page(int $total): LengthAwarePaginator
    {
        return new LengthAwarePaginator(range(1, min($total, 20)), $total, 20, 1);
    }

    public function test_settings_exist_with_safe_defaults_and_bounds(): void
    {
        $defs = ConfigRegistry::all();
        $this->assertTrue($defs['site.guest_limit_enabled']->default);
        $this->assertSame(6, $defs['site.guest_limit_count']->default);
        $this->assertFalse($defs['site.guest_limit_count']->validate(0)['ok']);
        $this->assertFalse($defs['site.guest_limit_count']->validate(51)['ok']);
        $this->assertTrue($defs['site.guest_limit_count']->validate(10)['ok']);
        foreach (['en', 'si', 'ta'] as $l) {
            app()->setLocale($l);
            $this->assertNotSame('admin.config.keys.site_guest_limit_count', __('admin.config.keys.site_guest_limit_count'));
            $this->assertNotSame('site.guest_more', __('site.guest_more'));
        }
    }

    public function test_guest_gets_limited_items_and_a_count(): void
    {
        $this->values(['site.guest_limit_count' => 4]);
        [$items, $preview] = GuestPreview::cut(Request::create('/materials'), range(1, 20), $this->page(37));
        $this->assertSame([1, 2, 3, 4], $items);
        $this->assertSame(['shown' => 4, 'total' => 37], $preview);
    }

    public function test_short_list_shows_everything_without_prompt(): void
    {
        $this->values([]);
        [$items, $preview] = GuestPreview::cut(Request::create('/jobs'), [1, 2, 3], $this->page(3));
        $this->assertSame([1, 2, 3], $items);
        $this->assertNull($preview);
    }

    public function test_admin_can_switch_the_limit_off(): void
    {
        $this->values(['site.guest_limit_enabled' => false]);
        $this->assertNull(GuestPreview::limit(Request::create('/jobs')));
        [$items, $preview] = GuestPreview::cut(Request::create('/jobs'), range(1, 20), $this->page(40));
        $this->assertCount(20, $items);
        $this->assertNull($preview);
    }

    public function test_guest_asking_for_a_later_page_goes_back_to_page_one(): void
    {
        $this->values([]);
        $this->get('/providers?page=3&district=LK-11')->assertRedirect('/providers?district=LK-11');
        $this->get('/providers?page=1')->assertOk();
    }

    public function test_guest_list_page_shows_prompt_not_next_link(): void
    {
        $this->values(['site.guest_limit_count' => 1]);
        $this->artisan('ironworks:demo-data')->assertSuccessful();
        $html = $this->get('/providers')->assertOk()->getContent();
        $this->assertStringContainsString('guest-more', $html);
        $this->assertStringContainsString('/sign-in', $html);
        $this->assertStringNotContainsString('page=2', $html);
    }
}
