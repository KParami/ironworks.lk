<?php

namespace Tests\Feature\Materials;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Materials\Models\MaterialQuote;
use App\Domain\Materials\Models\MaterialQuoteVersion;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-098 acceptance (FR-MAT-04/05): multi-line requests for quotation, immutable quote versions, exact-version award. */
class MaterialRfqTest extends TestCase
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

    private function supplier(string $phone, bool $verified = true): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'MATERIAL_SUPPLIER'], $this->h($u, true))->assertSuccessful();
        if ($verified) {
            ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'MATERIAL_SUPPLIER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
            $id = $this->postJson('/api/v1/me/material-products', [
                'category' => 'I.01', 'name' => 'Steel box bar 1x1 inch', 'description' => 'Mild steel box bar, 20 ft lengths.', 'unit' => 'length',
                'pricing' => 'quote', 'district' => 'LK-12', 'collect' => true,
            ], $this->h($u))->assertCreated()->json('id');
            $this->postJson("/api/v1/me/material-products/{$id}/publish", ['published' => true], $this->h($u))->assertOk();
        }

        return $u;
    }

    private function rfq(User $c, array $over = []): TestResponse
    {
        return $this->postJson('/api/v1/material-rfqs', $over + [
            'title' => 'Steel for warehouse roof', 'notes' => 'Galvanised preferred.', 'district' => 'LK-12', 'town' => 'Ja-Ela',
            'site_access' => 'Gate 2 behind the bus depot; lorry up to 20 ft.', 'required_by' => '2027-03-20', 'fulfilment' => 'delivery',
            'alternatives_allowed' => true, 'closes_in_days' => 5,
            'items' => [
                ['category' => 'I.01', 'description' => 'Box bar 1x1 inch 1.6 mm, 20 ft', 'quantity' => '120', 'unit' => 'length'],
                ['category' => 'I.02', 'description' => 'Roofing sheet 0.47 mm, 10 ft', 'quantity' => '60.5', 'unit' => 'sheet'],
            ],
        ], $this->h($c, true));
    }

    private function quote(User $s, string $rfqId, array $items, array $over = [], array $lineOver = []): TestResponse
    {
        return $this->postJson("/api/v1/material-rfqs/{$rfqId}/quotes", $over + [
            'valid_until' => '2027-03-15', 'available_from' => '2027-03-05', 'fulfilment' => 'delivery', 'delivery_fee' => '5000', 'loading_fee' => '1500',
            'discount' => '1000', 'tax' => '0', 'notes' => 'Prices include cutting.',
            'lines' => [
                ($lineOver[0] ?? []) + ['item_id' => $items[0]['id'], 'available' => true, 'unit_price' => '2450.50'],
                ($lineOver[1] ?? []) + ['item_id' => $items[1]['id'], 'available' => true, 'unit_price' => '3200', 'quantity' => '60.5', 'offered_spec' => '0.47 mm Lanwa colour sheet'],
            ],
        ], $this->h($s));
    }

    public function test_request_quote_versions_and_exact_award(): void
    {
        $c = $this->person('+94700003001');
        $s1 = $this->supplier('+94700003002');
        $s2 = $this->supplier('+94700003003');
        $pending = $this->supplier('+94700003004', false);
        $x = $this->person('+94700003005');

        // Validation: lines, date, category.
        $this->rfq($c, ['items' => []])->assertStatus(422);
        $this->rfq($c, ['required_by' => '2027-03-01'])->assertStatus(422)->assertJsonPath('error.code', 'materials.rfq_date');
        $this->rfq($c, ['items' => [['category' => 'J.01', 'description' => 'Warehouse', 'quantity' => '1', 'unit' => 'piece']]])->assertStatus(422)
            ->assertJsonPath('error.code', 'materials.invalid_category');
        $this->rfq($c, ['title' => '<b>bad</b> title here'])->assertStatus(422);

        $r = $this->rfq($c)->assertCreated()->assertJsonPath('status', 'open')->assertJsonPath('items.1.quantity', '60.500')
            ->assertJsonPath('site_access', 'Gate 2 behind the bus depot; lorry up to 20 ft.')->json();
        $items = $r['items'];
        // Matching verified suppliers (same district, product in a requested category) are told.
        $this->assertDatabaseHas('notifications', ['actor_id' => $s1->personalActor->id, 'kind' => 'material_rfq']);
        $this->assertDatabaseMissing('notifications', ['actor_id' => $pending->personalActor->id, 'kind' => 'material_rfq']);

        // Suppliers see district/town and lines, never the site access note or the customer's contact.
        $feed = $this->getJson('/api/v1/material-rfqs', $this->h($s1))->assertOk()->assertJsonPath('data.0.id', $r['id'])->assertJsonPath('data.0.site_access', null);
        $this->assertStringNotContainsString('+94700003001', (string) $feed->getContent());
        $this->getJson('/api/v1/material-rfqs', $this->h($x))->assertForbidden()->assertJsonPath('error.code', 'materials.not_supplier');
        $this->getJson("/api/v1/me/material-rfqs/{$r['id']}", $this->h($s1))->assertNotFound();

        // Quote rules.
        $this->quote($pending, $r['id'], $items)->assertForbidden()->assertJsonPath('error.code', 'materials.not_verified');
        $this->quote($s1, $r['id'], $items, ['fulfilment' => 'collection'])->assertStatus(422)->assertJsonPath('error.code', 'materials.quote_fulfilment');
        $this->quote($s1, $r['id'], $items, ['valid_until' => '2027-06-30'])->assertStatus(422)->assertJsonPath('error.code', 'materials.quote_validity');
        $this->quote($s1, $r['id'], $items, ['lines' => [['item_id' => $items[0]['id'], 'available' => true, 'unit_price' => '10']]])->assertStatus(422)
            ->assertJsonPath('error.code', 'materials.quote_lines');
        $this->quote($s1, $r['id'], $items, ['discount' => '99999999'])->assertStatus(422)->assertJsonPath('error.code', 'materials.quote_discount');

        // Totals are worked out on the server: 120 × 2450.50 + 60.5 × 3200 = 294060 + 193600 = 487660; +5000 +1500 −1000 = 493160.
        $q1 = $this->quote($s1, $r['id'], $items, ['total' => '1'])->assertCreated()->assertJsonPath('current_version', 1)
            ->assertJsonPath('versions.0.items_total', '487660.00')->assertJsonPath('versions.0.total', '493160.00')
            ->assertJsonPath('versions.0.lines.1.line_total', '193600.00')->assertJsonPath('rfq.site_access', null)->json();
        $this->assertDatabaseHas('notifications', ['actor_id' => $c->personalActor->id, 'kind' => 'material_quote']);
        // Second supplier: line 2 not available.
        $q2 = $this->quote($s2, $r['id'], $items, ['delivery_fee' => '0', 'loading_fee' => '0', 'discount' => '0'],
            [1 => ['available' => false, 'unit_price' => null, 'quantity' => null]])->assertCreated()->assertJsonPath('versions.0.total', '294060.00')->json();

        // A new version keeps the old one unchanged; versions can never be edited in the database.
        $this->quote($s1, $r['id'], $items, ['discount' => '3000'])->assertCreated()->assertJsonPath('current_version', 2)->assertJsonPath('versions.1.total', '491160.00')
            ->assertJsonPath('versions.0.total', '493160.00');
        $v1 = MaterialQuoteVersion::query()->where('quote_id', $q1['id'])->where('version', 1)->sole();
        try {
            DB::transaction(fn () => DB::table('material_quote_versions')->where('id', $v1->id)->update(['total' => '1.00']));
            $this->fail('version must be immutable');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        // Customer view: quotes with all versions; outsiders cannot see a quote.
        $this->getJson("/api/v1/me/material-rfqs/{$r['id']}", $this->h($c))->assertOk()->assertJsonCount(2, 'quotes');
        $this->getJson("/api/v1/material-quotes/{$q1['id']}", $this->h($x))->assertNotFound();
        $this->getJson("/api/v1/material-quotes/{$q1['id']}", $this->h($s2))->assertNotFound();

        // Messages between customer and one supplier.
        $this->postJson("/api/v1/material-quotes/{$q1['id']}/messages", ['body' => 'Can you deliver on the 10th?'], $this->h($c))->assertCreated();
        $this->getJson("/api/v1/material-quotes/{$q1['id']}/messages", $this->h($s1))->assertJsonPath('data.0.body', 'Can you deliver on the 10th?');
        $this->postJson("/api/v1/material-quotes/{$q1['id']}/messages", ['body' => 'Hi'], $this->h($s2))->assertNotFound();

        // Award: only the exact current, valid version.
        $this->postJson("/api/v1/me/material-rfqs/{$r['id']}/accept", ['version_id' => $v1->id], $this->h($c, true))->assertStatus(409)->assertJsonPath('error.code', 'materials.quote_outdated');
        $v2 = MaterialQuoteVersion::query()->where('quote_id', $q1['id'])->where('version', 2)->sole();
        $this->postJson("/api/v1/me/material-rfqs/{$r['id']}/accept", ['version_id' => $v2->id], $this->h($s1, true))->assertNotFound();
        $this->postJson("/api/v1/me/material-rfqs/{$r['id']}/accept", ['version_id' => $v2->id], $this->h($c, true))->assertOk()
            ->assertJsonPath('status', 'awarded')->assertJsonPath('accepted_version_id', $v2->id);
        $this->assertSame('accepted', MaterialQuote::query()->find($q1['id'])->status);
        $this->assertSame('declined', MaterialQuote::query()->find($q2['id'])->status);
        $this->postJson("/api/v1/me/material-rfqs/{$r['id']}/accept", ['version_id' => $v2->id], $this->h($c, true))->assertStatus(409);
        // Only the accepted supplier now sees the site access note.
        $this->getJson("/api/v1/material-rfqs/{$r['id']}", $this->h($s1))->assertOk()->assertJsonPath('site_access', 'Gate 2 behind the bus depot; lorry up to 20 ft.');
        $this->getJson("/api/v1/material-rfqs/{$r['id']}", $this->h($s2))->assertOk()->assertJsonPath('site_access', null);
        $this->assertDatabaseHas('notifications', ['actor_id' => $s2->personalActor->id, 'kind' => 'material_quote_update']);
        // The database allows only one accepted quote per request.
        $this->expectException(QueryException::class);
        DB::table('material_quotes')->where('id', $q2['id'])->update(['status' => 'accepted']);
    }

    public function test_limits_closing_withdraw_cancel_and_module_switch(): void
    {
        $c = $this->person('+94700003011');
        $s = $this->supplier('+94700003012');
        $r = $this->rfq($c, ['alternatives_allowed' => false])->assertCreated()->json();
        $this->quote($s, $r['id'], $r['items'], [], [0 => ['alternative' => true]])->assertStatus(422)->assertJsonPath('error.code', 'materials.no_alternatives');
        $this->quote($c, $r['id'], $r['items'])->assertForbidden();
        $q = $this->quote($s, $r['id'], $r['items'])->assertCreated()->json();
        $this->postJson("/api/v1/material-quotes/{$q['id']}/withdraw", [], $this->h($s))->assertOk()->assertJsonPath('status', 'withdrawn');
        $this->getJson("/api/v1/me/material-rfqs/{$r['id']}", $this->h($c))->assertJsonCount(0, 'quotes');
        $this->getJson("/api/v1/material-quotes/{$q['id']}", $this->h($c))->assertNotFound();
        // A withdrawn quote can be renewed with a new version.
        $this->quote($s, $r['id'], $r['items'])->assertCreated()->assertJsonPath('status', 'active')->assertJsonPath('current_version', 2);

        // Closing time: no new quotes after it (hourly job), but the customer can still award.
        $this->travel(6)->days();
        $this->artisan('ironworks:requests-expire')->expectsOutputToContain('Material quote requests closed: 1')->assertSuccessful();
        $this->quote($s, $r['id'], $r['items'])->assertStatus(409)->assertJsonPath('error.code', 'materials.rfq_closed');
        $this->getJson('/api/v1/material-rfqs', $this->h($s))->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/me/material-rfqs/{$r['id']}/cancel", [], $this->h($c))->assertOk()->assertJsonPath('status', 'cancelled');
        $this->postJson("/api/v1/me/material-rfqs/{$r['id']}/close", [], $this->h($c))->assertStatus(409);

        // Open-request limit and module switch.
        $this->publishConfig(['materials.max_open_rfqs' => 1]);
        $this->rfq($c, ['required_by' => '2027-03-30'])->assertCreated();
        $this->rfq($c, ['required_by' => '2027-03-30'])->assertStatus(409)->assertJsonPath('error.code', 'materials.too_many_rfqs');
        $this->setModule('materials', false, false);
        $this->rfq($c, ['required_by' => '2027-03-30'])->assertForbidden()->assertJsonPath('error.code', 'feature.disabled');
        $this->getJson('/api/v1/material-rfqs', $this->h($s))->assertForbidden();
        $this->getJson('/api/v1/me/material-rfqs', $this->h($c))->assertOk()->assertJsonCount(2, 'data');   // reading own work stays possible
    }
}
