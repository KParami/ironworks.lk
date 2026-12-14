<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-103 (SUR-01): robots, sitemap, canonical/hreflang and noindex rules of the public website. */
class SiteSeoTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        config(['ironworks.otp.test_code' => '246810']);
        Category::query()->where('module', 'materials')->update(['enabled' => true]);
        $this->setModule('materials', true, true);
        Cache::flush();
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    /** A published product and an unpublished one; returns [published id, draft id]. */
    private function products(): array
    {
        $s = $this->person('+94700008001');
        $this->postJson("/api/v1/actors/{$s->personalActor->id}/roles", ['role' => 'MATERIAL_SUPPLIER'], $this->h($s, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $s->personalActor->id)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $make = fn (string $name) => $this->postJson('/api/v1/me/material-products', ['category' => 'I.01', 'name' => $name,
            'description' => "Mild steel box bar,\n20 ft lengths, Lanka Steel. ".str_repeat('Strong and straight. ', 12),
            'unit' => 'length', 'pricing' => 'quote', 'district' => 'LK-12', 'collect' => true], $this->h($s))->assertCreated()->json('id');
        $a = $make('Box bar 1x1 inch');
        $draft = $make('Hidden draft bar');
        $this->postJson("/api/v1/me/material-products/{$a}/publish", ['published' => true], $this->h($s))->assertOk();
        $this->flushHeaders();

        return [$a, $draft];
    }

    private function production(): void
    {
        $this->app['env'] = 'production';
    }

    public function test_outside_production_nothing_is_indexed(): void
    {
        $this->get(self::SITE.'/robots.txt')->assertOk()->assertSeeText("Disallow: /\n", false);
        $this->get(self::SITE.'/sitemap.xml')->assertNotFound();
        $res = $this->get(self::SITE.'/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $res->getContent());
        $this->assertStringNotContainsString('rel="canonical"', $res->getContent());
    }

    public function test_production_public_pages_have_canonical_hreflang_and_sitemap(): void
    {
        [$a, $draft] = $this->products();
        // Sign in before switching to production (the test SMS adapter is refused there by design).
        $this->post(self::SITE.'/sign-in', ['phone' => '+94700008002']);
        $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->production();

        // Clean public page: indexable, canonical in the visitor's language, three languages plus x-default.
        $home = $this->get(self::SITE.'/?lang=si')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $html = $home->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="http://localhost?lang=si">', $html);
        foreach (['en', 'si', 'ta'] as $l) {
            $this->assertStringContainsString("<link rel=\"alternate\" hreflang=\"{$l}\" href=\"http://localhost?lang={$l}\">", $html);
        }
        $this->assertStringContainsString('<link rel="alternate" hreflang="x-default" href="http://localhost">', $html);
        $this->assertStringContainsString('<meta property="og:locale" content="si_LK">', $html);
        $this->assertStringNotContainsString('name="robots"', $html);

        // Product page: its own short description, page 2 of a list keeps its page number.
        $p = $this->get(self::SITE."/materials/{$a}?lang=en")->assertOk()->assertHeaderMissing('X-Robots-Tag')->getContent();
        $this->assertMatchesRegularExpression('/<meta name="description" content="Mild steel box bar, 20 ft lengths, Lanka Steel\. Strong[^"]{0,140}\.\.\.">/', $p);
        $this->assertStringContainsString("<link rel=\"canonical\" href=\"http://localhost/materials/{$a}?lang=en\">", $p);
        $this->assertStringContainsString('href="http://localhost/materials?lang=ta&amp;page=2"', $this->get(self::SITE.'/materials?page=2')->getContent());

        // Filtered lists: noindex but follow; private, transactional and missing pages: noindex, nofollow.
        $this->get(self::SITE.'/materials?district=LK-12')->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->get(self::SITE.'/materials/compare?'.http_build_query(['ids' => [$a, $draft]]))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get(self::SITE.'/account')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get(self::SITE.'/sign-in')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get(self::SITE.'/materials/00000000-0000-4000-8000-000000000000')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        // robots.txt points at the sitemap; the sitemap lists only what a guest can open, in three languages.
        $this->get(self::SITE.'/robots.txt')->assertOk()->assertSeeText('Disallow: /account', false)->assertSeeText('Sitemap: http://localhost/sitemap.xml', false);
        $xml = $this->get(self::SITE.'/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8')->getContent();
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString("<loc>http://localhost/materials/{$a}</loc>", $xml);
        $this->assertStringContainsString("hreflang=\"ta\" href=\"http://localhost/materials/{$a}?lang=ta\"", $xml);
        $this->assertStringContainsString('<loc>http://localhost/materials</loc>', $xml);
        $this->assertStringNotContainsString($draft, $xml);
        $this->assertStringNotContainsString('/properties', $xml);    // property module off
        $this->assertStringNotContainsString('+947', $xml);
        $this->assertStringNotContainsString('/account', $xml);
    }

    public function test_admin_host_and_api_are_never_indexed(): void
    {
        $this->production();
        $admin = (string) config('ironworks.hosts.admin');
        $this->get('http://'.$admin.'/sitemap.xml')->assertNotFound();
        $this->get('http://'.$admin.'/robots.txt')->assertNotFound();
        $this->getJson('/api/v1/health')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
