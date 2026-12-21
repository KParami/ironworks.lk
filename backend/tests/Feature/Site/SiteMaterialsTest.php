<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialProduct;
use App\Support\Quantity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-093w: building materials on the website for customers. */
class SiteMaterialsTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private string $product;

    private User $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ironworks.otp.test_code' => '246810']);
        Category::query()->where('module', 'materials')->update(['enabled' => true]);
        $this->setModule('materials', true, true);
        $s = $this->person('+94700000901');
        $h = fn (bool $i = false) => $this->as($s, $i) + ['X-Actor-Id' => $s->personalActor->id];
        $this->postJson("/api/v1/actors/{$s->personalActor->id}/roles", ['role' => 'MATERIAL_SUPPLIER'], $h(true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $s->personalActor->id)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->product = $this->postJson('/api/v1/me/material-products', ['category' => 'I.01', 'name' => 'Steel box bar 1x1 inch', 'description' => 'Mild steel box bar, 20 ft lengths.',
            'attributes' => ['thickness' => '1.6 mm'], 'unit' => 'length', 'pricing' => 'fixed', 'price' => '2450.50', 'min_order' => '2',
            'district' => 'LK-12', 'collect' => true, 'delivery_fee' => '1500'], $h())->json('id');
        $this->postJson("/api/v1/me/material-products/{$this->product}/stock", ['change' => '20', 'reason' => 'restock'], $h())->assertCreated();
        $this->postJson("/api/v1/me/material-products/{$this->product}/publish", ['published' => true], $h())->assertOk();
        $this->supplier = $s;
        $this->flushHeaders();
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
    }

    public function test_browse_and_total_in_three_languages(): void
    {
        $this->get(self::SITE.'/materials?lang=si')->assertOk()->assertSee(__('site.materials', [], 'si'))->assertSee('Steel box bar 1x1 inch')->assertSee('2,450.50');
        $this->get(self::SITE.'/?lang=ta')->assertSee(route('site.materials.index'), false);
        $page = $this->get(self::SITE."/materials/{$this->product}?lang=en&quantity=3&fulfilment=deliver")->assertOk()
            ->assertSee('1.6 mm')->assertSee('LKR 7,351.50')->assertSee('LKR 8,851.50')->assertSee(__('site.sign_in_to_order', [], 'en'));
        $this->assertStringNotContainsString('+94700000901', $page->getContent());
        $this->setModule('materials', false, false);
        $this->get(self::SITE.'/materials')->assertNotFound();
        $this->get(self::SITE.'/?lang=en')->assertDontSee(route('site.materials.index'), false);
    }

    public function test_customer_orders_and_follows_on_the_web(): void
    {
        $this->post(self::SITE."/materials/{$this->product}/order", ['quantity' => '3', 'fulfilment' => 'deliver', 'site_district' => 'LK-12'])->assertRedirect();
        $this->assertSame(0, MaterialOrder::query()->count());

        $this->signIn('+94700000902');
        $this->post(self::SITE."/materials/{$this->product}/order", ['quantity' => '30', 'fulfilment' => 'deliver', 'site_district' => 'LK-12'])->assertSessionHasErrors('form');
        $this->post(self::SITE."/materials/{$this->product}/order", ['quantity' => '3', 'fulfilment' => 'deliver', 'site_district' => 'LK-12', 'note' => 'Gate side'])->assertRedirect();
        $o = MaterialOrder::query()->sole();
        $this->assertSame('8851.50', $o->total);
        $this->assertSame('17', Quantity::normal((string) MaterialProduct::query()->find($this->product)->stock));
        $this->get(self::SITE.'/my-orders')->assertOk()->assertSee($o->number);
        $this->get(self::SITE."/my-orders/{$o->id}")->assertOk()->assertSee(__('site.ostatus_placed', [], 'en'));

        $sh = fn (bool $i = false) => $this->as($this->supplier, $i) + ['X-Actor-Id' => $this->supplier->personalActor->id];
        $this->postJson("/api/v1/material-orders/{$o->id}/confirm", [], $sh(true))->assertOk();
        $this->postJson("/api/v1/material-orders/{$o->id}/deliveries", ['quantity' => '3'], $sh(true))->assertOk();
        $this->flushHeaders();
        $this->post(self::SITE."/my-orders/{$o->id}/issue", ['kind' => 'damaged', 'description' => 'One length bent', 'wants' => 'replacement'])->assertRedirect();
        $this->post(self::SITE."/my-orders/{$o->id}/received")->assertSessionHasErrors('form'); // problem still open
        $issue = $o->issues()->sole();
        $this->postJson("/api/v1/material-issues/{$issue->id}/agree", ['note' => 'Will replace'], $sh())->assertOk();
        $this->flushHeaders();
        $this->post(self::SITE."/my-orders/{$o->id}/message", ['body' => 'Thank you'])->assertRedirect();
        $this->post(self::SITE."/my-orders/{$o->id}/received")->assertRedirect(self::SITE."/my-orders/{$o->id}");
        $this->get(self::SITE."/my-orders/{$o->id}")->assertSee(__('site.ostatus_completed', [], 'en'))->assertSee('Will replace')->assertSee('Thank you');
    }

    public function test_someone_else_cannot_see_or_change_the_order(): void
    {
        $this->signIn('+94700000903');
        $this->post(self::SITE."/materials/{$this->product}/order", ['quantity' => '2', 'fulfilment' => 'collect', 'site_district' => 'LK-12'])->assertRedirect();
        $o = MaterialOrder::query()->sole();
        $this->post(self::SITE.'/sign-out');
        $this->signIn('+94700000904');
        $this->get(self::SITE."/my-orders/{$o->id}")->assertNotFound();
        $this->post(self::SITE."/my-orders/{$o->id}/cancel")->assertSessionHasErrors();
        $this->assertSame('placed', $o->fresh()->status);
        $this->post(self::SITE.'/sign-out');
        $this->signIn('+94700000901'); // the supplier
        $this->get(self::SITE."/my-orders/{$o->id}")->assertNotFound();
    }

    /** IW-142: list pages show our own "Your advert here" place, in every language, never labelled Sponsored. */
    public function test_list_page_shows_house_advert_slot_not_labelled_sponsored(): void
    {
        foreach (['en', 'si', 'ta'] as $lang) {
            $html = $this->get(self::SITE.'/materials?lang='.$lang)->assertOk()->assertSee(__('site.adslot_t', [], $lang))->getContent();
            $this->assertSame(1, preg_match('~<a class="adcard house adslot"[^>]*>.*?</a>~s', $html, $m));
            $this->assertStringNotContainsString('class="sponsored"', $m[0]); // no Sponsored label: it is not an advert
            $this->assertStringContainsString(route('site.sign-in'), $m[0]); // guests are sent to sign in first
        }
    }
}
