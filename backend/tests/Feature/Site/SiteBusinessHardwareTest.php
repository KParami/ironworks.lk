<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialProduct;
use App\Domain\Materials\Models\MaterialQuote;
use App\Domain\Materials\Models\MaterialRfq;
use App\Support\Quantity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-051c: My business → Hardware on the website — products and stock, orders, BOQ quotes (supplier side). */
class SiteBusinessHardwareTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private User $supplier;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        config(['ironworks.otp.test_code' => '246810']);
        Category::query()->where('module', 'materials')->update(['enabled' => true]);
        $this->setModule('materials', true, true);
        $this->supplier = $this->supplier('+94700002301');
        $this->customer = $this->person('+94700002302');
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function supplier(string $phone): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'MATERIAL_SUPPLIER'], $this->h($u, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'MATERIAL_SUPPLIER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->flushHeaders();

        return $u;
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
        $this->get(self::SITE.'/my-business')->assertOk(); // the only selling profile opens
    }

    private function productForm(array $over = []): array
    {
        return $over + ['category' => 'I.01', 'name' => 'Steel box bar 1x1 inch', 'description' => 'Mild steel box bar, 20 ft lengths.',
            'attributes' => ['thickness' => '1.6 mm', 'size' => ''], 'unit' => 'length', 'pricing' => 'fixed', 'price' => '2450.50', 'min_order' => '2',
            'low_stock_at' => '5', 'district' => 'LK-12', 'area' => 'Ja-Ela', 'collect' => '1', 'delivery_fee' => '1500', 'delivery_note' => ''];
    }

    public function test_product_stock_publish_and_an_order_from_confirm_to_handover(): void
    {
        $this->signIn('+94700002301');
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-business/products?lang={$l}")->assertOk()->assertSee(__('site.hw_no_products', [], $l));
        }
        $this->get(self::SITE.'/my-business/products/new?lang=en')->assertOk()->assertSee('value="I.01"', false);
        $this->post(self::SITE.'/my-business/products', $this->productForm(['name' => '<script>']))->assertSessionHasErrors('name');
        $this->post(self::SITE.'/my-business/products', $this->productForm())->assertRedirect();
        $p = MaterialProduct::query()->sole();
        $this->assertSame(['1.6 mm', false], [$p->attributes['thickness'], (bool) $p->published]);
        $this->assertArrayNotHasKey('size', $p->attributes);

        $this->post(self::SITE."/my-business/products/{$p->id}/stock", ['change' => '0', 'reason' => 'restock'])->assertSessionHasErrors('change');
        $this->post(self::SITE."/my-business/products/{$p->id}/stock", ['change' => '20', 'reason' => 'restock', 'note' => 'Lorry from Colombo'])->assertRedirect();
        $this->post(self::SITE."/my-business/products/{$p->id}/stock", ['change' => '-50', 'reason' => 'damaged'])->assertSessionHasErrors('form');
        $this->post(self::SITE."/my-business/products/{$p->id}/publish", ['published' => '1'])->assertRedirect();
        $this->assertSame(['20', true], [Quantity::normal((string) $p->fresh()->stock), (bool) $p->fresh()->published]);
        $this->get(self::SITE."/my-business/products/{$p->id}?lang=en")->assertOk()->assertSee('Lorry from Colombo')->assertSee(__('site.hw_is_published', [], 'en'));

        // A customer orders through the normal API; the supplier works the order on the website.
        $this->postJson("/api/v1/materials/{$p->id}/orders", ['quantity' => '4', 'fulfilment' => 'deliver', 'site_district' => 'LK-12', 'site_area' => 'Kandana'],
            $this->h($this->customer, true))->assertCreated();
        $this->flushHeaders();
        $o = MaterialOrder::query()->sole();
        $html = $this->get(self::SITE.'/my-business?lang=en')->getContent();
        $this->assertMatchesRegularExpression('#id="stat-orders_to_confirm"><dt>[^<]+</dt><dd>1</dd>#', $html);
        $page = $this->get(self::SITE."/my-business/orders/{$o->id}?lang=en")->assertOk()->assertSee('id="placed-actions"', false)->assertSee('Kandana');
        $this->assertStringNotContainsString('+94700002302', $page->getContent());

        $this->post(self::SITE."/my-business/orders/{$o->id}/confirm")->assertRedirect();
        $this->post(self::SITE."/my-business/orders/{$o->id}/preparing")->assertRedirect();
        $this->post(self::SITE."/my-business/orders/{$o->id}/deliveries", ['quantity' => '9'])->assertSessionHasErrors('form'); // more than ordered
        $this->post(self::SITE."/my-business/orders/{$o->id}/deliveries", ['quantity' => '4', 'vehicle' => 'LB-1234'])->assertRedirect();
        $this->assertSame(['delivered', '4'], [$o->fresh()->status, Quantity::normal((string) $o->fresh()->delivered_qty)]);

        $this->postJson("/api/v1/material-orders/{$o->id}/issues", ['kind' => 'damaged', 'description' => 'One length bent', 'wants' => 'replacement'], $this->h($this->customer))->assertOk();
        $this->flushHeaders();
        $issue = $o->issues()->sole();
        $this->post(self::SITE."/my-business/material-issues/{$issue->id}/agree", ['note' => 'Will replace on Monday'])->assertRedirect();
        $this->assertSame(['agreed', 'Will replace on Monday'], [$issue->fresh()->status, $issue->fresh()->supplier_note]);
        $this->post(self::SITE."/my-business/orders/{$o->id}/message", ['body' => 'Replacement coming Monday'])->assertRedirect();
        $this->get(self::SITE."/my-business/orders/{$o->id}?lang=si")->assertOk()->assertSee('Replacement coming Monday')->assertSee(__('site.istatus_agreed', [], 'si'));
    }

    public function test_boq_quote_line_by_line_with_versions_and_order_on_acceptance(): void
    {
        $id = $this->postJson('/api/v1/me/material-products', ['category' => 'I.01', 'name' => 'Steel box bar 1x1 inch', 'description' => 'Mild steel box bar, 20 ft lengths.',
            'unit' => 'length', 'pricing' => 'quote', 'district' => 'LK-12', 'collect' => true], $this->h($this->supplier))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/material-products/{$id}/publish", ['published' => true], $this->h($this->supplier))->assertOk();
        $rfqId = $this->postJson('/api/v1/material-rfqs', ['title' => 'Steel for warehouse roof', 'district' => 'LK-12', 'town' => 'Ja-Ela',
            'site_access' => 'Gate 2 behind the bus depot', 'required_by' => '2027-03-20', 'fulfilment' => 'delivery', 'alternatives_allowed' => false, 'closes_in_days' => 5,
            'items' => [['category' => 'I.01', 'description' => 'Box bar 1x1 inch 1.6 mm, 20 ft', 'quantity' => '120', 'unit' => 'length'],
                ['category' => 'I.02', 'description' => 'Roofing sheet 0.47 mm, 10 ft', 'quantity' => '60', 'unit' => 'sheet']]], $this->h($this->customer, true))->assertCreated()->json('id');
        $this->flushHeaders();
        $r = MaterialRfq::query()->with('items')->sole();
        [$a, $b] = [$r->items[0]->id, $r->items[1]->id];

        $this->signIn('+94700002301');
        $this->get(self::SITE.'/my-business/boq?lang=ta')->assertOk()->assertSee('Steel for warehouse roof');
        $this->get(self::SITE."/my-business/boq/{$rfqId}?lang=en")->assertOk()->assertSee('id="boq-form"', false)->assertDontSee('Gate 2 behind the bus depot');

        $form = fn (array $lines, array $over = []) => $over + ['fulfilment' => 'delivery', 'delivery_fee' => '5000', 'loading_fee' => '', 'discount' => '1000', 'tax' => '',
            'available_from' => '2027-03-05', 'valid_until' => '2027-03-15', 'notes' => 'Galvanised available.', 'lines' => $lines];
        $this->post(self::SITE."/my-business/boq/{$rfqId}/quote", $form([['item_id' => $a, 'available' => '1', 'quantity' => '120', 'unit_price' => ''],
            ['item_id' => $b, 'available' => '0']]))->assertSessionHasErrors('lines.0.unit_price');
        $this->post(self::SITE."/my-business/boq/{$rfqId}/quote", $form([['item_id' => $a, 'available' => '1', 'quantity' => '120', 'unit_price' => '2400', 'alternative' => '1'],
            ['item_id' => $b, 'available' => '0']]))->assertSessionHasErrors('form'); // alternatives not allowed
        $this->post(self::SITE."/my-business/boq/{$rfqId}/quote", $form([['item_id' => $a, 'available' => '1', 'quantity' => '120', 'unit_price' => '2400', 'offered_spec' => 'Lanwa 1.6 mm'],
            ['item_id' => $b, 'available' => '0'], ], ['total' => '1']))->assertRedirect();
        $q = MaterialQuote::query()->with('versions')->sole();
        // Server-side totals: 120 × 2,400 = 288,000 + 5,000 − 1,000 = 292,000 (a posted "total" is ignored).
        $this->assertSame('292000.00', $q->versions->last()->total);
        $this->post(self::SITE."/my-business/boq/{$rfqId}/quote", $form([['item_id' => $a, 'available' => '1', 'quantity' => '120', 'unit_price' => '2350'],
            ['item_id' => $b, 'available' => '0']]))->assertRedirect();
        $this->assertSame([2, '286000.00'], [$q->fresh()->current_version, $q->fresh()->versions->last()->total]);
        $this->get(self::SITE.'/my-business/boq-quotes?lang=en')->assertOk()->assertSee('286,000.00');

        // The customer accepts on the API: the supplier sees the order and, now, the site access note.
        $v = $q->fresh()->versions->last();
        $this->postJson("/api/v1/me/material-rfqs/{$rfqId}/accept", ['version_id' => $v->id], $this->h($this->customer, true))->assertOk();
        $this->flushHeaders();
        $o = MaterialOrder::query()->sole();
        $this->get(self::SITE."/my-business/boq-quotes/{$q->id}?lang=en")->assertOk()->assertSee('id="go-order"', false)->assertSee('Gate 2 behind the bus depot');
        $line = $o->lines()->sole();
        $this->get(self::SITE."/my-business/orders/{$o->id}?lang=en")->assertOk()->assertSee('Box bar 1x1 inch 1.6 mm, 20 ft')->assertSee('id="delivery-form"', false);
        $this->post(self::SITE."/my-business/orders/{$o->id}/deliveries", ['quantity' => '120', 'line_id' => $line->id])->assertRedirect();
        $this->assertSame('delivered', $o->fresh()->status);
    }

    public function test_others_cannot_reach_products_orders_or_quotes(): void
    {
        $pid = $this->postJson('/api/v1/me/material-products', $this->productForm(['attributes' => ['thickness' => '1.6 mm'], 'collect' => true, 'delivery_note' => null]),
            $this->h($this->supplier))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/material-products/{$pid}/stock", ['change' => '10', 'reason' => 'restock'], $this->h($this->supplier))->assertCreated();
        $this->postJson("/api/v1/me/material-products/{$pid}/publish", ['published' => true], $this->h($this->supplier))->assertOk();
        $this->postJson("/api/v1/materials/{$pid}/orders", ['quantity' => '2', 'fulfilment' => 'collect', 'site_district' => 'LK-12'], $this->h($this->customer, true))->assertCreated();
        $this->flushHeaders();
        $o = MaterialOrder::query()->sole();

        $this->supplier('+94700002303');
        $this->signIn('+94700002303');
        $this->get(self::SITE."/my-business/products/{$pid}")->assertNotFound();
        $this->post(self::SITE."/my-business/products/{$pid}", $this->productForm(['name' => 'Taken over']))->assertNotFound();
        $this->post(self::SITE."/my-business/products/{$pid}/stock", ['change' => '-10', 'reason' => 'damaged'])->assertNotFound();
        $this->post(self::SITE."/my-business/products/{$pid}/publish", ['published' => '0'])->assertNotFound();
        $this->get(self::SITE."/my-business/orders/{$o->id}")->assertNotFound();
        $this->post(self::SITE."/my-business/orders/{$o->id}/confirm")->assertNotFound();
        $this->post(self::SITE."/my-business/orders/{$o->id}/message", ['body' => 'hi'])->assertNotFound();
        $this->assertSame(['Steel box bar 1x1 inch', 'placed', true], [MaterialProduct::query()->find($pid)->name, $o->fresh()->status, (bool) MaterialProduct::query()->find($pid)->published]);
        $this->post(self::SITE.'/sign-out');

        // The customer has no supplier role; a service-provider-only profile has no Hardware section.
        $this->post(self::SITE.'/sign-in', ['phone' => '+94700002302']);
        $this->post(self::SITE.'/sign-in/code', ['code' => '246810']);
        $this->get(self::SITE."/my-business/orders/{$o->id}")->assertRedirect(self::SITE.'/my-business/choose');
        $this->post(self::SITE.'/sign-out');
        $sp = $this->person('+94700002304');
        $this->postJson("/api/v1/actors/{$sp->personalActor->id}/roles", ['role' => 'SERVICE_PROVIDER'], $this->h($sp, true))->assertSuccessful();
        $this->flushHeaders();
        $this->signIn('+94700002304');
        $this->get(self::SITE.'/my-business/products')->assertNotFound();
        $this->get(self::SITE.'/my-business/boq')->assertNotFound();
    }

    public function test_module_off_stops_new_products_and_boq_but_keeps_existing_orders_readable(): void
    {
        $this->signIn('+94700002301');
        $this->setModule('materials', true, false);
        $this->get(self::SITE.'/my-business/products/new')->assertNotFound();
        $this->post(self::SITE.'/my-business/products', $this->productForm())->assertNotFound();
        $this->get(self::SITE.'/my-business/boq')->assertNotFound();
        $this->get(self::SITE.'/my-business/products')->assertOk();
        $this->get(self::SITE.'/my-business/orders')->assertOk();
        $this->assertSame(0, MaterialProduct::query()->count());
    }
}
