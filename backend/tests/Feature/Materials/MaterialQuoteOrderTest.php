<?php

namespace Tests\Feature\Materials;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialQuoteVersion;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-101 acceptance (FR-MAT-05/07/08): an accepted quote becomes a tracked order, delivered and checked line by line. */
class MaterialQuoteOrderTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        $this->setModule('materials', true, true);
        Category::query()->where('module', 'materials')->update(['enabled' => true]);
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
        $id = $this->postJson('/api/v1/me/material-products', ['category' => 'I.01', 'name' => 'Steel box bar 1x1 inch', 'description' => 'Mild steel box bar, 20 ft lengths.',
            'unit' => 'length', 'pricing' => 'quote', 'district' => 'LK-12', 'collect' => true], $this->h($u))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/material-products/{$id}/publish", ['published' => true], $this->h($u))->assertOk();

        return $u;
    }

    /** Request with two lines; s1 quotes only line 1, s2 quotes both. Returns [rfq, versionOfS1, versionOfS2]. */
    private function awardable(User $c, User $s1, User $s2): array
    {
        $r = $this->postJson('/api/v1/material-rfqs', [
            'title' => 'Steel for warehouse roof', 'district' => 'LK-12', 'town' => 'Ja-Ela', 'site_access' => 'Gate 2 behind the bus depot.',
            'required_by' => '2027-03-20', 'fulfilment' => 'delivery', 'closes_in_days' => 5,
            'items' => [['category' => 'I.01', 'description' => 'Box bar 1x1 inch 1.6 mm, 20 ft', 'quantity' => '120', 'unit' => 'length'],
                ['category' => 'I.02', 'description' => 'Roofing sheet 0.47 mm, 10 ft', 'quantity' => '60', 'unit' => 'sheet']],
        ], $this->h($c, true))->assertCreated()->json();
        $base = ['valid_until' => '2027-03-15', 'available_from' => '2027-03-05', 'fulfilment' => 'delivery', 'delivery_fee' => '5000', 'loading_fee' => '1500',
            'discount' => '1000', 'tax' => '0'];
        $q1 = $this->postJson("/api/v1/material-rfqs/{$r['id']}/quotes", $base + ['lines' => [
            ['item_id' => $r['items'][0]['id'], 'available' => true, 'unit_price' => '2450.50', 'offered_spec' => 'Lanka Steel 1.6 mm'],
            ['item_id' => $r['items'][1]['id'], 'available' => false]]], $this->h($s1))->assertCreated()->json('id');
        $q2 = $this->postJson("/api/v1/material-rfqs/{$r['id']}/quotes", $base + ['lines' => [
            ['item_id' => $r['items'][0]['id'], 'available' => true, 'unit_price' => '2500'],
            ['item_id' => $r['items'][1]['id'], 'available' => true, 'unit_price' => '3200']]], $this->h($s2))->assertCreated()->json('id');

        return [$r, MaterialQuoteVersion::query()->where('quote_id', $q1)->sole(), MaterialQuoteVersion::query()->where('quote_id', $q2)->sole()];
    }

    public function test_accepted_quote_becomes_an_order_delivered_line_by_line(): void
    {
        $c = $this->person('+94700006001');
        $s1 = $this->supplier('+94700006002');
        $s2 = $this->supplier('+94700006003');
        $x = $this->person('+94700006004');
        [$r, $v1] = $this->awardable($c, $s1, $s2);

        $orderId = $this->postJson("/api/v1/me/material-rfqs/{$r['id']}/accept", ['version_id' => $v1->id], $this->h($c, true))->assertOk()->json('order_id');
        $this->assertNotNull($orderId);
        $this->assertDatabaseHas('notifications', ['actor_id' => $s1->personalActor->id, 'kind' => 'material_order']);
        // 120 × 2,450.50 = 294,060; + loading 1,500 − discount 1,000 = goods 294,560; + delivery 5,000 = 299,560. Only the available line.
        $o = $this->getJson("/api/v1/material-orders/{$orderId}", $this->h($c))->assertOk()->assertJsonPath('source', 'quote')->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('total', '299560.00')->assertJsonPath('goods_amount', '294560.00')->assertJsonPath('delivery_fee', '5000.00')->assertJsonPath('fulfilment', 'deliver')
            ->assertJsonPath('rfq.number', $r['number'])->assertJsonPath('quote.discount', '1000.00')->assertJsonPath('needed_by', '2027-03-20')
            ->assertJsonCount(1, 'lines')->assertJsonPath('lines.0.quantity', '120')->assertJsonPath('lines.0.offered_spec', 'Lanka Steel 1.6 mm')->json();
        $line = $o['lines'][0]['id'];
        // The accepted supplier sees the order and the site note; others never.
        $this->getJson("/api/v1/material-orders/{$orderId}", $this->h($s1))->assertOk()->assertJsonPath('side', 'supplier')->assertJsonPath('rfq.site_access', 'Gate 2 behind the bus depot.');
        $this->getJson("/api/v1/material-orders/{$orderId}", $this->h($s2))->assertNotFound();
        $this->getJson("/api/v1/material-orders/{$orderId}", $this->h($x))->assertNotFound();
        $this->getJson('/api/v1/me/material-rfqs/'.$r['id'], $this->h($c))->assertJsonPath('order_id', $orderId);
        // No second confirmation: the supplier already committed to the version.
        $this->postJson("/api/v1/material-orders/{$orderId}/confirm", [], $this->h($s1, true))->assertStatus(409);

        // Deliveries name a line of this order; never more than quoted.
        $deliver = fn (array $b, ?User $u = null) => $this->postJson("/api/v1/material-orders/{$orderId}/deliveries", $b, $this->h($u ?? $s1, true));
        $this->postJson("/api/v1/material-orders/{$orderId}/dispatched", [], $this->h($s1))->assertOk();
        $deliver(['quantity' => '10'])->assertStatus(422)->assertJsonPath('error.code', 'materials.invalid_line');
        $deliver(['quantity' => '10', 'line_id' => '00000000-0000-4000-8000-000000000000'])->assertStatus(422)->assertJsonPath('error.code', 'materials.invalid_line');
        $deliver(['quantity' => '121', 'line_id' => $line])->assertStatus(422)->assertJsonPath('error.code', 'materials.over_delivery');
        $deliver(['quantity' => '60', 'line_id' => $line], $s2)->assertNotFound();
        $deliver(['quantity' => '60', 'line_id' => $line, 'vehicle' => 'LH-1234'])->assertOk()->assertJsonPath('lines.0.delivered_qty', '60')
            ->assertJsonPath('status', 'dispatched')->assertJsonPath('deliveries.0.line_id', $line);

        // An issue names the line; its quantity cannot exceed that line.
        $issue = fn (array $b) => $this->postJson("/api/v1/material-orders/{$orderId}/issues", $b + ['kind' => 'damaged', 'description' => 'Five bars bent in transport.', 'wants' => 'replacement'], $this->h($c));
        $issue(['line_id' => $line, 'quantity' => '121'])->assertStatus(422)->assertJsonPath('error.code', 'materials.invalid_quantity');
        $issue(['quantity' => '5'])->assertStatus(422)->assertJsonPath('error.code', 'materials.invalid_quantity');
        $issue(['line_id' => $line, 'quantity' => '5'])->assertOk()->assertJsonPath('status', 'disputed')->assertJsonPath('issues.0.line_id', $line);
        $issueId = MaterialOrder::query()->find($orderId)->issues()->sole()->id;
        $this->postJson("/api/v1/material-issues/{$issueId}/agree", ['note' => 'Will replace on the next lorry.'], $this->h($s1))->assertOk();

        // Rest of the line: every line complete → delivered amount recorded; customer confirms receipt.
        $deliver(['quantity' => '60', 'line_id' => $line])->assertOk()->assertJsonPath('lines.0.delivered_qty', '120')->assertJsonPath('delivered_qty', '1');
        $deliver(['quantity' => '1', 'line_id' => $line])->assertStatus(422);
        $this->postJson("/api/v1/material-orders/{$orderId}/received", [], $this->h($c))->assertOk()->assertJsonPath('status', 'completed');

        // The database keeps a quote order and a product order apart.
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('material_orders')->where('id', $orderId)->update(['stock_held' => true]));
    }

    public function test_cancelling_and_lines_on_product_orders(): void
    {
        $c = $this->person('+94700006011');
        $s1 = $this->supplier('+94700006012');
        $s2 = $this->supplier('+94700006013');
        [$r, , $v2] = $this->awardable($c, $s1, $s2);
        $orderId = $this->postJson("/api/v1/me/material-rfqs/{$r['id']}/accept", ['version_id' => $v2->id], $this->h($c, true))->assertOk()->json('order_id');
        $this->getJson("/api/v1/material-orders/{$orderId}", $this->h($s2))->assertOk()->assertJsonCount(2, 'lines')->assertJsonPath('lines.1.line_total', '192000.00');
        // Nothing delivered yet: no issue except "missing" after dispatch.
        $this->postJson("/api/v1/material-orders/{$orderId}/issues", ['kind' => 'damaged', 'description' => 'Bent bars.', 'wants' => 'refund'], $this->h($c))
            ->assertStatus(409)->assertJsonPath('error.code', 'materials.not_delivered');
        // The customer may cancel before work starts, with the normal rules; the request stays awarded.
        $this->postJson("/api/v1/material-orders/{$orderId}/cancel", ['reason' => 'Plans changed'], $this->h($c))->assertOk()->assertJsonPath('status', 'cancelled');
        $this->getJson('/api/v1/me/material-rfqs/'.$r['id'], $this->h($c))->assertJsonPath('status', 'awarded');

        // Product orders never take a line.
        $p = $this->postJson('/api/v1/me/material-products', ['category' => 'I.01', 'name' => 'Cement 50 kg', 'description' => 'Ordinary Portland cement bags.',
            'unit' => 'bag', 'pricing' => 'fixed', 'price' => '2300', 'min_order' => '1', 'district' => 'LK-12', 'collect' => true], $this->h($s1))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/material-products/{$p}/stock", ['change' => '100', 'reason' => 'restock'], $this->h($s1))->assertCreated();
        $this->postJson("/api/v1/me/material-products/{$p}/publish", ['published' => true], $this->h($s1))->assertOk();
        $po = $this->postJson("/api/v1/materials/{$p}/orders", ['quantity' => '10', 'fulfilment' => 'collect', 'site_district' => 'LK-12'], $this->h($c, true))
            ->assertCreated()->assertJsonPath('source', 'product')->json('id');
        $this->postJson("/api/v1/material-orders/{$po}/confirm", [], $this->h($s1, true))->assertOk();
        $this->postJson("/api/v1/material-orders/{$po}/deliveries", ['quantity' => '5', 'line_id' => $orderId], $this->h($s1, true))->assertStatus(422)
            ->assertJsonPath('error.code', 'materials.invalid_line');
        $this->postJson("/api/v1/material-orders/{$po}/deliveries", ['quantity' => '5'], $this->h($s1, true))->assertOk();
    }
}
