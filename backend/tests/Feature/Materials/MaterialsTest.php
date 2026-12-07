<?php

namespace Tests\Feature\Materials;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialProduct;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use App\Support\Quantity;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-093 acceptance: products, stock ledger, atomic reservation (no overselling), delivery limits, problems. */
class MaterialsTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase, StaffTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setModule('materials', true, true);
        Category::query()->where('module', 'materials')->update(['enabled' => true]);
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function supplier(string $phone, bool $verified = true): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'MATERIAL_SUPPLIER'], $this->h($u, true))->assertSuccessful();
        if ($verified) {
            ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'MATERIAL_SUPPLIER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        }

        return $u;
    }

    private function product(User $s, array $over = [], string $stock = '100'): string
    {
        $id = $this->postJson('/api/v1/me/material-products', $over + [
            'category' => 'I.01', 'name' => 'Steel box bar 1x1 inch', 'description' => 'Mild steel box bar, 20 ft lengths.', 'brand' => 'Lanwa',
            'attributes' => ['size' => '1x1 inch', 'thickness' => '1.6 mm', 'length' => '20 ft'], 'unit' => 'length', 'pricing' => 'fixed', 'price' => '2450.50',
            'min_order' => '2', 'low_stock_at' => '10', 'district' => 'LK-12', 'collect' => true, 'delivery_fee' => '1500',
        ], $this->h($s))->assertCreated()->assertJsonPath('published', false)->assertJsonPath('stock', '0')->json('id');
        $this->postJson("/api/v1/me/material-products/{$id}/stock", ['change' => $stock, 'reason' => 'restock', 'note' => 'Opening stock'], $this->h($s))->assertCreated();
        $this->postJson("/api/v1/me/material-products/{$id}/publish", ['published' => true], $this->h($s))->assertOk();

        return $id;
    }

    private function order(User $c, string $p, string $qty, string $fulfil = 'deliver', int $status = 201): ?string
    {
        $r = $this->postJson("/api/v1/materials/{$p}/orders", ['quantity' => $qty, 'fulfilment' => $fulfil, 'site_district' => 'LK-12', 'site_area' => 'Ja-Ela'], $this->h($c, true))->assertStatus($status);

        return $status === 201 ? $r->json('id') : null;
    }

    public function test_quantity_helper_is_exact(): void
    {
        $this->assertSame(12500, Quantity::toMilli('12.5'));
        $this->assertSame('12.5', Quantity::fromMilli(12500));
        $this->assertSame('3', Quantity::normal('3.000'));
        $this->assertSame(367575, Quantity::times('2450.50', '1.5'));
        $this->assertSame(1, Quantity::times('0.01', '0.5')); // half a cent rounds up
        $this->assertSame(490100, Quantity::times('2450.50', '2'));
    }

    public function test_products_stock_ledger_and_public_listing(): void
    {
        $pending = $this->supplier('+94700000871', false);
        $s = $this->supplier('+94700000872');
        $x = $this->person('+94700000873');

        $this->postJson('/api/v1/me/material-products', ['category' => 'I.01', 'name' => 'Box bar', 'description' => 'Mild steel box bar.', 'unit' => 'length',
            'pricing' => 'fixed', 'price' => '100', 'district' => 'LK-12'], $this->h($x))->assertForbidden()->assertJsonPath('error.code', 'materials.not_supplier');
        $draft = $this->postJson('/api/v1/me/material-products', ['category' => 'I.01', 'name' => 'Box bar', 'description' => 'Mild steel box bar.', 'unit' => 'length',
            'pricing' => 'fixed', 'price' => '100', 'district' => 'LK-12'], $this->h($pending))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/material-products/{$draft}/publish", ['published' => true], $this->h($pending))->assertForbidden()->assertJsonPath('error.code', 'materials.not_verified');
        $this->postJson('/api/v1/me/material-products', ['category' => 'I.01', 'name' => 'Box bar', 'description' => 'Mild steel box bar.', 'unit' => 'length',
            'pricing' => 'fixed', 'district' => 'LK-12'], $this->h($s))->assertStatus(422)->assertJsonPath('error.code', 'materials.price_required');
        $this->postJson('/api/v1/me/material-products', ['category' => 'I.01', 'name' => 'Box bar', 'description' => 'Mild steel box bar.', 'unit' => 'length',
            'pricing' => 'fixed', 'price' => '100', 'district' => 'LK-12', 'collect' => false], $this->h($s))->assertStatus(422)->assertJsonPath('error.code', 'materials.no_fulfilment');
        $this->postJson('/api/v1/me/material-products', ['category' => 'G.12', 'name' => 'Box bar', 'description' => 'Mild steel box bar.', 'unit' => 'length',
            'pricing' => 'fixed', 'price' => '100', 'district' => 'LK-12'], $this->h($s))->assertStatus(422)->assertJsonPath('error.code', 'materials.invalid_category');
        $quote = $this->postJson('/api/v1/me/material-products', ['category' => 'I.02', 'name' => 'Custom gate sheet', 'description' => 'Cut to size on request.', 'unit' => 'sheet',
            'pricing' => 'quote', 'district' => 'LK-12'], $this->h($s))->assertCreated()->assertJsonPath('price', null)->json('id');
        $this->postJson("/api/v1/me/material-products/{$quote}/publish", ['published' => true], $this->h($s))->assertOk();
        $p = $this->product($s);

        // Stock never below zero; every change is in the ledger, which cannot be edited.
        $this->postJson("/api/v1/me/material-products/{$p}/stock", ['change' => '-101', 'reason' => 'damaged'], $this->h($s))->assertStatus(409)->assertJsonPath('error.code', 'materials.stock_negative');
        $this->postJson("/api/v1/me/material-products/{$p}/stock", ['change' => '-2.5', 'reason' => 'damaged', 'note' => 'Rusted'], $this->h($s))->assertCreated()
            ->assertJsonPath('data.0.change', '-2.5')->assertJsonPath('data.0.balance', '97.5');
        $this->postJson("/api/v1/me/material-products/{$p}/stock", ['change' => '1', 'reason' => 'restock'], $this->h($x))->assertForbidden();
        $this->postJson("/api/v1/me/material-products/{$p}/stock", ['change' => '1', 'reason' => 'restock'], $this->h($pending))->assertNotFound();
        try {
            DB::transaction(fn () => DB::table('material_stock_moves')->where('product_id', $p)->delete());
            $this->fail('ledger must be frozen');
        } catch (QueryException) {
        }
        try {
            DB::transaction(fn () => DB::table('material_products')->where('id', $p)->update(['stock' => -1]));
            $this->fail('negative stock must be refused');
        } catch (QueryException) {
        }

        $list = $this->getJson('/api/v1/materials?category=I&district=LK-12')->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertStringNotContainsString('+9470000087', (string) $list->getContent());
        $this->getJson("/api/v1/materials/{$p}")->assertOk()->assertJsonPath('price', '2450.50')->assertJsonPath('stock_status', 'in_stock')
            ->assertJsonPath('attributes.thickness', '1.6 mm')->assertJsonPath('available', '97.5')->assertJsonMissingPath('low_stock_at');
        $this->getJson("/api/v1/materials/{$quote}")->assertJsonPath('stock_status', 'ask');
        $this->getJson("/api/v1/materials/{$draft}")->assertNotFound();
        $this->getJson('/api/v1/materials?q=box&in_stock=1')->assertJsonPath('meta.total', 1);
    }

    public function test_orders_reserve_stock_atomically_and_never_oversell(): void
    {
        $s = $this->supplier('+94700000881');
        $c1 = $this->person('+94700000882');
        $c2 = $this->person('+94700000883');
        $p = $this->product($s, [], '10');

        $this->order($s, $p, '2', 'deliver', 409);                                             // own product
        $this->order($c1, $p, '1', 'deliver', 422);                                            // below minimum (2)
        $o1 = $this->order($c1, $p, '6');
        $this->getJson("/api/v1/material-orders/{$o1}", $this->h($c1))->assertJsonPath('goods_amount', '14703.00')
            ->assertJsonPath('delivery_fee', '1500.00')->assertJsonPath('total', '16203.00')->assertJsonPath('status', 'placed');
        $this->assertSame('4', Quantity::normal((string) MaterialProduct::query()->find($p)->stock));
        $this->order($c2, $p, '5', 'collect', 409);                                            // only 4 left
        $this->assertSame('materials.out_of_stock', $this->postJson("/api/v1/materials/{$p}/orders", ['quantity' => '5', 'fulfilment' => 'collect', 'site_district' => 'LK-12'], $this->h($c2, true))->json('error.code'));
        $o2 = $this->order($c2, $p, '4', 'collect');
        $this->assertSame('0', Quantity::normal((string) MaterialProduct::query()->find($p)->stock));
        $this->getJson("/api/v1/materials/{$p}")->assertJsonPath('stock_status', 'out');

        // Decline gives stock back; customers cannot confirm their own order.
        $this->postJson("/api/v1/material-orders/{$o2}/confirm", [], $this->h($c2, true))->assertForbidden();
        $this->postJson("/api/v1/material-orders/{$o2}/decline", ['reason' => 'Lorry broken'], $this->h($s))->assertOk()->assertJsonPath('status', 'declined');
        $this->assertSame('4', Quantity::normal((string) MaterialProduct::query()->find($p)->stock));

        // Unconfirmed orders expire and give stock back.
        $o3 = $this->order($c2, $p, '3', 'collect');
        $this->travel(25)->hours();
        $this->artisan('ironworks:requests-expire')->assertSuccessful();
        $this->assertSame('expired', MaterialOrder::query()->find($o3)->status);
        $this->assertSame('expired', MaterialOrder::query()->find($o1)->status); // never confirmed either
        $this->postJson("/api/v1/material-orders/{$o1}/confirm", [], $this->h($s, true))->assertStatus(409);
        $this->assertSame('10', Quantity::normal((string) MaterialProduct::query()->find($p)->stock));
        $this->getJson("/api/v1/me/material-products/{$p}/stock", $this->h($s))->assertJsonPath('data.0.reason', 'release');
    }

    public function test_delivery_limits_receipt_problems_and_cancellation(): void
    {
        $s = $this->supplier('+94700000891');
        $c = $this->person('+94700000892');
        $x = $this->person('+94700000893');
        $p = $this->product($s);
        $o = $this->order($c, $p, '10');

        $this->getJson("/api/v1/material-orders/{$o}", $this->h($x))->assertNotFound();
        $this->postJson("/api/v1/material-orders/{$o}/confirm", [], $this->h($s, true))->assertOk()->assertJsonPath('status', 'confirmed');
        $this->postJson("/api/v1/material-orders/{$o}/cancel", [], $this->h($s))->assertStatus(422); // supplier needs a reason
        $this->postJson("/api/v1/material-orders/{$o}/preparing", [], $this->h($s))->assertOk()->assertJsonPath('status', 'preparing');
        $this->postJson("/api/v1/material-orders/{$o}/cancel", [], $this->h($c))->assertStatus(409); // customer too late
        $this->postJson("/api/v1/material-orders/{$o}/dispatched", [], $this->h($s))->assertOk()->assertJsonPath('status', 'dispatched');
        $this->postJson("/api/v1/material-orders/{$o}/deliveries", ['quantity' => '6', 'vehicle' => 'LH-0000'], $this->h($s, true))->assertOk()
            ->assertJsonPath('delivered_qty', '6')->assertJsonPath('status', 'dispatched');
        $this->postJson("/api/v1/material-orders/{$o}/deliveries", ['quantity' => '5'], $this->h($s, true))->assertStatus(422)->assertJsonPath('error.code', 'materials.over_delivery');
        try {
            DB::transaction(fn () => DB::table('material_orders')->where('id', $o)->update(['delivered_qty' => 11]));
            $this->fail('over-delivery must be refused by the database');
        } catch (QueryException) {
        }
        $this->postJson("/api/v1/material-orders/{$o}/received", [], $this->h($c))->assertStatus(409);
        $this->postJson("/api/v1/material-orders/{$o}/deliveries", ['quantity' => '4'], $this->h($s, true))->assertOk()->assertJsonPath('status', 'delivered');

        // A problem is reported, answered, then the customer confirms receipt.
        $issue = $this->postJson("/api/v1/material-orders/{$o}/issues", ['kind' => 'damaged', 'quantity' => '1', 'description' => 'One length bent', 'wants' => 'replacement'], $this->h($c))
            ->assertOk()->assertJsonPath('status', 'disputed')->json('issues.0.id');
        $this->postJson("/api/v1/material-orders/{$o}/received", [], $this->h($c))->assertStatus(409);
        $this->postJson("/api/v1/material-issues/{$issue}/agree", ['note' => 'Will replace tomorrow'], $this->h($c))->assertForbidden();
        $this->postJson("/api/v1/material-issues/{$issue}/reject", [], $this->h($s))->assertStatus(422);
        $this->postJson("/api/v1/material-issues/{$issue}/agree", ['note' => 'Will replace tomorrow'], $this->h($s))->assertOk()->assertJsonPath('status', 'agreed');
        $this->postJson("/api/v1/me/material-products/{$p}/stock", ['change' => '1', 'reason' => 'return', 'note' => 'Bent length back'], $this->h($s))->assertCreated();
        $this->postJson("/api/v1/material-orders/{$o}/received", [], $this->h($c))->assertOk()->assertJsonPath('status', 'completed')->assertJsonPath('deliveries.0.customer_ack_at', fn ($v) => $v !== null);

        // Supplier cancels a confirmed order with a reason: the rest comes back to stock.
        $o2 = $this->order($c, $p, '5', 'collect');
        $before = Quantity::normal((string) MaterialProduct::query()->find($p)->stock);
        $this->postJson("/api/v1/material-orders/{$o2}/confirm", [], $this->h($s, true))->assertOk();
        $this->postJson("/api/v1/material-orders/{$o2}/dispatched", [], $this->h($s))->assertStatus(409); // collection order
        $this->postJson("/api/v1/material-orders/{$o2}/deliveries", ['quantity' => '2'], $this->h($s, true))->assertOk();
        $this->postJson("/api/v1/material-orders/{$o2}/cancel", ['reason' => 'Rest out of stock'], $this->h($s))->assertOk()->assertJsonPath('cancelled_by', 'supplier');
        $this->assertSame(Quantity::fromMilli(Quantity::toMilli($before) + 3000), Quantity::normal((string) MaterialProduct::query()->find($p)->stock));

        // Messages are private to the two sides.
        $this->postJson("/api/v1/material-orders/{$o}/messages", ['body' => 'Thanks'], $this->h($c))->assertCreated();
        $this->getJson("/api/v1/material-orders/{$o}/messages", $this->h($s))->assertOk()->assertJsonPath('data.0.mine', false);
        $this->getJson("/api/v1/material-orders/{$o}/messages", $this->h($x))->assertNotFound();
        $this->getJson('/api/v1/material-orders?as=supplier', $this->h($s))->assertJsonCount(2, 'data');
        $this->assertDatabaseHas('notifications', ['actor_id' => $s->personalActor->id, 'kind' => 'material_order']);

        // Suspended supplier: products disappear and actions are refused.
        Actor::query()->whereKey($s->personalActor->id)->update(['status' => 'suspended', 'suspended_at' => now()]);
        $this->getJson('/api/v1/materials')->assertJsonPath('meta.total', 0);
        $this->postJson("/api/v1/me/material-products/{$p}/stock", ['change' => '1', 'reason' => 'restock'], $this->h($s))->assertForbidden();
    }

    public function test_quote_only_cannot_be_ordered_and_staff_can_hide(): void
    {
        $s = $this->supplier('+94700000895');
        $c = $this->person('+94700000896');
        $q = $this->product($s, ['pricing' => 'quote', 'price' => null], '5');
        $this->order($c, $q, '2', 'deliver', 409);
        $p = $this->product($s);

        $mod = app(StaffAccountService::class)->create('mod@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]);
        $mod->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();
        $now = now()->getTimestamp();
        $this->withSession([Auth::guard('staff')->getName() => $mod->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now])
            ->get(self::ADMIN.'/materials')->assertOk()->assertSee('Steel box bar 1x1 inch');
        $this->post(self::ADMIN."/materials/products/{$p}/hide", ['hide' => 1, 'reason' => 'Wrong photos'])->assertSessionHas('status');
        $this->getJson("/api/v1/materials/{$p}")->assertNotFound();
        $this->get(self::ADMIN.'/materials?tab=orders&status=placed')->assertOk();
        $this->get(self::ADMIN.'/materials?tab=issues')->assertOk();
    }
}
