<?php

namespace Tests\Feature\Site;

use App\Support\Portal\BizMenu;
use Tests\TestCase;

/** IW-130: "My business" side menu lists only what the profile may open. */
class BizMenuTest extends TestCase
{
    private function routes(array $items): array
    {
        return array_values(array_filter(array_map(fn ($i) => $i['route'] ?? null, $items)));
    }

    public function test_menu_has_overview_role_links_and_account_group(): void
    {
        $r = $this->routes(BizMenu::items(['SERVICE_PROVIDER', 'ADVERTISER'], []));
        $this->assertSame('site.portal.home', $r[0]);
        $this->assertContains('site.biz.requests', $r);
        $this->assertContains('site.biz.ads', $r);
        $this->assertContains('site.biz.billing', $r);
        $this->assertNotContains('site.biz.hw.products', $r);
        foreach ($r as $name) {
            $this->assertTrue(app('router')->has($name), $name);
        }
    }

    public function test_switched_off_module_hides_its_links(): void
    {
        $r = $this->routes(BizMenu::items(['MATERIAL_SUPPLIER'], ['MATERIAL_SUPPLIER' => false]));
        $this->assertNotContains('site.biz.hw.products', $r);
    }

    public function test_no_active_role_shows_no_money_links(): void
    {
        $r = $this->routes(BizMenu::items([], []));
        $this->assertSame(['site.portal.home', 'site.portal.start'], $r);
        $this->assertContains('site.portal.choose', $this->routes(BizMenu::items([], [], true)));
    }

    public function test_every_role_link_route_exists_and_labels_are_translated(): void
    {
        $all = ['SERVICE_PROVIDER', 'MATERIAL_SUPPLIER', 'TOOL_RENTAL_PROVIDER', 'LABOUR_PROVIDER', 'PROPERTY_PROVIDER', 'EMPLOYER', 'ADVERTISER'];
        foreach (['en', 'si', 'ta'] as $l) {
            app()->setLocale($l);
            foreach (BizMenu::items($all, []) as $i) {
                $this->assertStringNotContainsString('site.', $i['label']);
                if (isset($i['route'])) {
                    $this->assertTrue(app('router')->has($i['route']), $i['route']);
                }
            }
        }
    }
}
