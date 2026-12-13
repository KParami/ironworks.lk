<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Rentals\Models\RentalBooking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-091w: equipment rental on the website for customers (browse, price, book, follow the booking). */
class SiteRentalsTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private string $item;

    private User $provider;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ironworks.otp.test_code' => '246810']);
        Category::query()->where('module', 'rental')->update(['enabled' => true]);
        $this->setModule('rentals', true, true);
        $p = $this->person('+94700000861');
        $h = fn (bool $i = false) => $this->as($p, $i) + ['X-Actor-Id' => $p->personalActor->id];
        $this->postJson("/api/v1/actors/{$p->personalActor->id}/roles", ['role' => 'TOOL_RENTAL_PROVIDER'], $h(true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $p->personalActor->id)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->item = $this->postJson('/api/v1/me/rental-items', ['category' => 'G.12', 'title' => 'Welding machine 300A', 'description' => 'Inverter welder with cables.',
            'district' => 'LK-12', 'rate_day' => '2500', 'deposit' => '10000', 'charges_note' => 'Late return: one day rate per day.', 'delivery' => true], $h())->json('id');
        $this->postJson("/api/v1/me/rental-items/{$this->item}/units", ['code' => 'W-01', 'serial' => 'SN-SECRET-9'], $h())->assertCreated();
        $this->postJson("/api/v1/me/rental-items/{$this->item}/publish", ['published' => true], $h())->assertOk();
        $this->provider = $p;
        $this->flushHeaders();
    }

    private function d(int $n): string
    {
        return today('Asia/Colombo')->addDays($n)->toDateString();
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
    }

    public function test_browse_and_price_in_three_languages_without_private_details(): void
    {
        $list = $this->get(self::SITE.'/rentals?lang=si')->assertOk()->assertSee(__('site.rentals', [], 'si'))->assertSee('Welding machine 300A');
        $this->assertStringNotContainsString('SN-SECRET', $list->getContent());
        $this->get(self::SITE.'/?lang=ta')->assertSee(route('site.rentals.index'), false);
        $page = $this->get(self::SITE."/rentals/{$this->item}?lang=en&start={$this->d(2)}&end={$this->d(4)}&quantity=1")->assertOk()
            ->assertSee('LKR 7,500.00 for 3 days')->assertSee('Deposit (to the provider): LKR 10,000.00')->assertSee('Late return: one day rate per day.')
            ->assertSee(__('site.sign_in_to_book', [], 'en'));
        $this->assertStringNotContainsString('SN-SECRET', $page->getContent());
        $this->assertStringNotContainsString('+94700000861', $page->getContent());
        $this->get(self::SITE."/rentals/{$this->item}?start={$this->d(-2)}&end={$this->d(1)}")->assertOk()->assertSee(__('errors.rentals.invalid_dates', [], 'en'));
        $this->get(self::SITE.'/rentals/00000000-0000-0000-0000-000000000000')->assertNotFound();

        // Module off: pages and links disappear.
        $this->setModule('rentals', false, false);
        $this->get(self::SITE.'/rentals')->assertNotFound();
        $this->get(self::SITE.'/?lang=en')->assertDontSee(route('site.rentals.index'), false);
    }

    public function test_customer_books_and_follows_the_booking_on_the_web(): void
    {
        $this->post(self::SITE."/rentals/{$this->item}/book", [])->assertRedirect(); // signed out → sign-in
        $this->assertSame(0, RentalBooking::query()->count());

        $this->signIn('+94700000862');
        $this->post(self::SITE."/rentals/{$this->item}/book", ['start_date' => $this->d(3), 'end_date' => $this->d(4), 'quantity' => 1,
            'site_district' => 'LK-12', 'purpose' => '<script>x</script>'])->assertSessionHasErrors('purpose');
        $res = $this->post(self::SITE."/rentals/{$this->item}/book", ['start_date' => $this->d(3), 'end_date' => $this->d(4), 'quantity' => 1,
            'delivery' => 1, 'site_district' => 'LK-12', 'site_area' => 'Ja-Ela', 'purpose' => 'Welding a gate frame']);
        $b = RentalBooking::query()->sole();
        $res->assertRedirect(self::SITE."/my-rentals/{$b->id}");
        $this->assertTrue($b->delivery);
        $this->get(self::SITE.'/my-rentals')->assertOk()->assertSee($b->number);
        $this->get(self::SITE."/my-rentals/{$b->id}")->assertOk()->assertSee(__('site.bstatus_requested', [], 'en'))->assertSee('LKR 5,000.00');

        // Provider proposes other dates in the app; the customer accepts them on the web.
        $ph = $this->as($this->provider) + ['X-Actor-Id' => $this->provider->personalActor->id];
        $this->postJson("/api/v1/rental-bookings/{$b->id}/propose", ['start_date' => $this->d(5), 'end_date' => $this->d(7)], $ph)->assertOk();
        $this->flushHeaders();
        $this->get(self::SITE."/my-rentals/{$b->id}")->assertSee(__('site.accept_new_dates', [], 'en'));
        $this->post(self::SITE."/my-rentals/{$b->id}/accept-proposal")->assertRedirect(self::SITE."/my-rentals/{$b->id}");
        $this->assertSame('confirmed', $b->fresh()->status);
        $this->post(self::SITE."/my-rentals/{$b->id}/message", ['body' => 'Please deliver at 8am'])->assertRedirect();
        $this->get(self::SITE."/my-rentals/{$b->id}")->assertSee('Please deliver at 8am')->assertSee('W-01');

        // Handover, return and a charge in the app; the customer confirms and disputes on the web.
        $this->travelTo(today('Asia/Colombo')->addDays(5)->setTime(9, 0));
        $ph = $this->as($this->provider) + ['X-Actor-Id' => $this->provider->personalActor->id];
        $this->postJson("/api/v1/rental-bookings/{$b->id}/handover", ['condition_note' => 'Working, minor scratches'], $ph)->assertOk();
        $this->flushHeaders();
        $this->post(self::SITE."/my-rentals/{$b->id}/acknowledge", ['note' => 'Agreed'])->assertRedirect();
        $this->assertNotNull($b->fresh()->acknowledged_at);
        $ph = $this->as($this->provider) + ['X-Actor-Id' => $this->provider->personalActor->id];
        $this->postJson("/api/v1/rental-bookings/{$b->id}/return", ['condition_note' => 'Cable damaged'], $ph)->assertOk();
        $charge = $this->postJson("/api/v1/rental-bookings/{$b->id}/charges", ['kind' => 'damage', 'description' => 'New cable', 'amount' => '3500'], $ph)->json('charges.0.id');
        $this->flushHeaders();
        $this->post(self::SITE."/rental-charges/{$charge}/dispute", [])->assertSessionHasErrors();
        $this->post(self::SITE."/rental-charges/{$charge}/dispute", ['note' => 'It was already worn'])->assertRedirect(self::SITE."/my-rentals/{$b->id}");
        $this->get(self::SITE."/my-rentals/{$b->id}")->assertSee('It was already worn')->assertSee(__('site.cstatus_disputed', [], 'en'));
    }

    public function test_someone_else_cannot_see_or_change_the_booking(): void
    {
        $this->signIn('+94700000863');
        $this->post(self::SITE."/rentals/{$this->item}/book", ['start_date' => $this->d(3), 'end_date' => $this->d(4), 'quantity' => 1,
            'site_district' => 'LK-12', 'purpose' => 'Welding a gate frame'])->assertRedirect();
        $b = RentalBooking::query()->sole();
        $this->post(self::SITE.'/sign-out');

        $this->signIn('+94700000864');
        $this->get(self::SITE."/my-rentals/{$b->id}")->assertNotFound();
        $this->post(self::SITE."/my-rentals/{$b->id}/cancel")->assertSessionHasErrors();
        $this->post(self::SITE."/my-rentals/{$b->id}/message", ['body' => 'hello'])->assertSessionHasErrors();
        $this->assertSame('requested', $b->fresh()->status);
        // The provider's own booking page on the website is not a customer page.
        $this->post(self::SITE.'/sign-out');
        $this->signIn('+94700000861');
        $this->get(self::SITE."/my-rentals/{$b->id}")->assertNotFound();
    }
}
