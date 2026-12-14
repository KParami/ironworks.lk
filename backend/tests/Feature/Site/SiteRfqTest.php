<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialQuote;
use App\Domain\Materials\Models\MaterialQuoteVersion;
use App\Domain\Materials\Models\MaterialRfq;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-098w: customer side of material requests for quotation on the website. */
class SiteRfqTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        config(['ironworks.otp.test_code' => '246810']);
        $this->setModule('materials', true, true);
        Category::query()->where('module', 'materials')->update(['enabled' => true]);
    }

    private function h(User $u): array
    {
        return $this->as($u) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
    }

    public function test_customer_posts_a_request_compares_quotes_and_accepts_on_the_web(): void
    {
        $s = $this->person('+94700003021');
        $this->postJson("/api/v1/actors/{$s->personalActor->id}/roles", ['role' => 'MATERIAL_SUPPLIER'], $this->as($s, true) + ['X-Actor-Id' => $s->personalActor->id])->assertSuccessful();
        ActorRole::query()->where('actor_id', $s->personalActor->id)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->flushHeaders();

        $this->get(self::SITE.'/my-quote-requests/new')->assertRedirect();   // signed out: asked to sign in
        $this->signIn('+94700003022');
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-quote-requests/new?lang={$l}")->assertOk()->assertSee(__('site.rfq_new', [], $l))->assertSee(__('site.rfq_site_help', [], $l));
        }
        $form = ['title' => 'Steel for warehouse roof', 'district' => 'LK-12', 'town' => 'Ja-Ela', 'required_by' => '2027-03-20', 'fulfilment' => 'delivery',
            'closes_in_days' => '7', 'site_access' => 'Gate 2 behind the depot',
            'items' => [
                ['category' => 'I.01', 'description' => 'Box bar 1x1 inch', 'quantity' => '120', 'unit' => 'length'],
                ['category' => 'I.02', 'description' => '', 'quantity' => '', 'unit' => 'piece'],   // empty row ignored
                ['category' => 'I.02', 'description' => 'Roofing sheet 0.47 mm', 'quantity' => '60', 'unit' => 'sheet'],
            ]];
        $this->post(self::SITE.'/my-quote-requests', ['items' => [['category' => 'I.01', 'description' => '', 'quantity' => '', 'unit' => 'piece']]] + $form)
            ->assertSessionHasErrors('items');
        $this->post(self::SITE.'/my-quote-requests', $form)->assertRedirect()->assertSessionHasNoErrors();
        $r = MaterialRfq::query()->with('items')->sole();
        $this->assertCount(2, $r->items);

        // A supplier quotes through the app/API.
        $sh = $this->h($s);
        $this->postJson("/api/v1/material-rfqs/{$r->id}/quotes", ['valid_until' => '2027-03-15', 'available_from' => '2027-03-05', 'fulfilment' => 'delivery', 'delivery_fee' => '5000',
            'lines' => [['item_id' => $r->items[0]->id, 'available' => true, 'unit_price' => '2450.50'], ['item_id' => $r->items[1]->id, 'available' => true, 'unit_price' => '3200']]], $sh)->assertCreated();
        $this->flushHeaders();
        $q = MaterialQuote::query()->sole();

        $page = $this->get(self::SITE."/my-quote-requests/{$r->id}?lang=en")->assertOk()->assertSee('491,060.00')->assertSee(__('site.mq_accept', [], 'en'))->getContent();
        $this->assertStringNotContainsString('+94700003021', $page);
        $this->post(self::SITE."/material-quotes/{$q->id}/message", ['body' => 'Can you deliver on the 10th?'])->assertRedirect();
        $this->get(self::SITE."/material-quotes/{$q->id}")->assertOk()->assertSee('Can you deliver on the 10th?');

        $v = MaterialQuoteVersion::query()->sole();
        // IW-101: accepting makes a confirmed order; the customer lands on it, with every quoted line.
        $res = $this->post(self::SITE."/my-quote-requests/{$r->id}/accept", ['version_id' => $v->id]);
        $o = MaterialOrder::query()->sole();
        $res->assertRedirect(route('site.materials.order', $o->id));
        $this->assertSame(['awarded', 'confirmed', 0], [$r->fresh()->status, $o->status, (int) $o->product_id]);
        $this->get(self::SITE."/my-quote-requests/{$r->id}?lang=en")->assertSee(__('site.rfq_st_awarded', [], 'en'))->assertDontSee(__('site.mq_accept', [], 'en'))
            ->assertSee(__('site.mq_view_order', [], 'en'));
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-orders/{$o->id}?lang={$l}")->assertOk()->assertSee(__('site.mq_item', [], $l))->assertSee('491,060.00')
                ->assertSee(__('site.mq_from_request', ['number' => $r->number], $l));
        }
        // Problems need something delivered first.
        $this->post(self::SITE."/my-orders/{$o->id}/issue", ['kind' => 'damaged', 'description' => 'Bent bars.', 'wants' => 'refund'])->assertSessionHasErrors('form');
        $this->get(self::SITE.'/my-quote-requests?lang=en')->assertOk()->assertSee('Steel for warehouse roof');
    }

    public function test_other_people_cannot_open_a_request_or_quote_and_module_switch(): void
    {
        $this->signIn('+94700003031');
        $this->post(self::SITE.'/my-quote-requests', ['title' => 'Cement for slab', 'district' => 'LK-12', 'town' => 'Ja-Ela', 'required_by' => '2027-03-20',
            'fulfilment' => 'either', 'items' => [['category' => 'I.01', 'description' => 'Cement 50 kg', 'quantity' => '40', 'unit' => 'bag']]])->assertRedirect();
        $r = MaterialRfq::query()->sole();
        $this->post(self::SITE.'/sign-out');

        $this->signIn('+94700003032');
        $this->get(self::SITE."/my-quote-requests/{$r->id}")->assertNotFound();
        $this->post(self::SITE."/my-quote-requests/{$r->id}/cancel")->assertNotFound();
        $this->assertSame('open', $r->fresh()->status);

        $this->setModule('materials', false, false);
        $this->get(self::SITE.'/my-quote-requests/new')->assertNotFound();
        $this->get(self::SITE.'/my-quote-requests')->assertOk();   // own history stays readable
    }
}
