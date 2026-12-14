<?php

namespace Tests\Feature\Materials;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Materials\Models\MaterialOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-102 acceptance (FR-MAT-04): compare up to four listed products and their suppliers, in the API and on the website. */
class MaterialCompareTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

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

        return $u;
    }

    private function product(User $s, string $name, array $over = [], bool $publish = true): string
    {
        $id = $this->postJson('/api/v1/me/material-products', $over + ['category' => 'I.01', 'name' => $name, 'description' => 'Mild steel box bar, 20 ft lengths.',
            'unit' => 'length', 'pricing' => 'quote', 'district' => 'LK-12', 'collect' => true], $this->h($s))->assertCreated()->json('id');
        if ($publish) {
            $this->postJson("/api/v1/me/material-products/{$id}/publish", ['published' => true], $this->h($s))->assertOk();
        }

        return $id;
    }

    private function completedOrder(User $s, User $c, string $productId): void
    {
        (new MaterialOrder)->forceFill(['number' => 'MAT-27-'.strtoupper(Str::random(6)), 'product_id' => $productId, 'supplier_actor_id' => $s->personalActor->id,
            'customer_actor_id' => $c->personalActor->id, 'created_by_user_id' => $c->id, 'product_name' => 'Box bar', 'unit' => 'length', 'quantity' => '10',
            'delivered_qty' => '10', 'unit_price' => '2400.00', 'goods_amount' => '24000.00', 'fulfilment' => 'collect', 'delivery_fee' => '0', 'total' => '24000.00',
            'site_district' => 'LK-12', 'status' => 'completed', 'stock_held' => false])->save();
    }

    public function test_compare_products_and_suppliers(): void
    {
        $s1 = $this->supplier('+94700007001');
        $s2 = $this->supplier('+94700007002');
        $c = $this->person('+94700007003');
        $a = $this->product($s1, 'Box bar 1x1 inch', ['brand' => 'Lanka Steel', 'delivery_fee' => '2500', 'delivery_note' => 'Gampaha and Colombo only']);
        $b = $this->product($s2, 'Box bar 1x1 inch heavy');
        $draft = $this->product($s2, 'Unpublished bar', [], false);
        $this->completedOrder($s1, $c, $a);
        $this->completedOrder($s1, $c, $a);
        $this->flushHeaders();

        // Order kept as asked; unpublished and unknown ids skipped; supplier facts included; no owner-only fields.
        $res = $this->getJson('/api/v1/materials/compare?'.http_build_query(['ids' => [$b, $draft, $a, '00000000-0000-4000-8000-000000000000']]))->assertOk();
        $this->assertSame([$b, $a], array_column($res->json('data'), 'id'));
        $res->assertJsonPath('data.1.supplier.completed_orders', 2)->assertJsonPath('data.0.supplier.completed_orders', 0)->assertJsonPath('data.1.brand', 'Lanka Steel')
            ->assertJsonPath('data.1.delivery_fee', '2500.00');
        $this->assertArrayNotHasKey('stock', $res->json('data.0'));
        $this->assertArrayNotHasKey('published', $res->json('data.0'));
        $this->getJson('/api/v1/materials/compare?'.http_build_query(['ids' => [$a, $b, $a, $b, $a]]))->assertStatus(422);
        $this->getJson('/api/v1/materials/compare?ids[]=not-a-uuid')->assertStatus(422);
        $this->getJson('/api/v1/materials/compare')->assertStatus(422);

        // Website: tick boxes on the list, compare in three languages; fewer than two → back with a message.
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/materials?lang={$l}")->assertOk()->assertSee(__('site.mc_help', [], $l));
            $page = $this->get(self::SITE.'/materials/compare?'.http_build_query(['ids' => [$a, $b], 'lang' => $l]))->assertOk()
                ->assertSee(__('site.mc_completed', [], $l))->assertSee('Lanka Steel')->assertSee('2,500.00')->assertSee('Gampaha and Colombo only');
            $this->assertStringNotContainsString('Unpublished bar', $page->getContent());
        }
        $this->get(self::SITE.'/materials/compare?'.http_build_query(['ids' => [$a, $draft]]))->assertRedirect(route('site.materials.index'))->assertSessionHasErrors('compare');

        // Module off: compare is closed too.
        $this->setModule('materials', false, false);
        $this->getJson('/api/v1/materials/compare?'.http_build_query(['ids' => [$a, $b]]))->assertStatus(403);
        $this->get(self::SITE.'/materials/compare?'.http_build_query(['ids' => [$a, $b]]))->assertNotFound();
    }
}
