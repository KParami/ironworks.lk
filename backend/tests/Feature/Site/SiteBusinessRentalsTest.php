<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Rentals\Models\RentalBlock;
use App\Domain\Rentals\Models\RentalBooking;
use App\Domain\Rentals\Models\RentalItem;
use App\Domain\Rentals\Models\RentalUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-051d: My business → Machine hire on the website — items, units, blocked dates, bookings from request to completion. */
class SiteBusinessRentalsTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private User $provider;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ironworks.otp.test_code' => '246810']);
        $this->setModule('rentals', true, true);
        Category::query()->where('module', 'rental')->update(['enabled' => true]);
        $this->provider = $this->rentalProvider('+94700002401');
        $this->customer = $this->person('+94700002402');
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function d(int $days): string
    {
        return today('Asia/Colombo')->addDays($days)->toDateString();
    }

    private function rentalProvider(string $phone): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'TOOL_RENTAL_PROVIDER'], $this->h($u, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'TOOL_RENTAL_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->flushHeaders();

        return $u;
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
        $this->get(self::SITE.'/my-business')->assertOk();
    }

    private function itemForm(array $over = []): array
    {
        return $over + ['category' => 'G.12', 'title' => 'Welding machine 300A', 'description' => 'Inverter welding machine with cables and holder.',
            'brand' => 'Lincoln', 'model' => '', 'condition' => 'good', 'district' => 'LK-12', 'area' => 'Kadawatha', 'delivery' => '1', 'operator' => 'optional',
            'rate_day' => '2500', 'rate_week' => '14000', 'rate_month' => '', 'rate_hour' => '', 'deposit' => '10000', 'charges_note' => 'Late return: one day rate per day.', 'min_days' => '1'];
    }

    public function test_item_units_blocks_and_a_booking_from_request_to_completion(): void
    {
        $this->signIn('+94700002401');
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-business/machines?lang={$l}")->assertOk()->assertSee(__('site.rt_no_items', [], $l));
        }
        // The type list must offer the rental categories (regression: wrong module name gave an empty list).
        $this->get(self::SITE.'/my-business/machines/new?lang=en')->assertOk()->assertSee('value="G.12"', false);
        $this->post(self::SITE.'/my-business/machines', $this->itemForm(['rate_day' => '0']))->assertSessionHasErrors('rate_day');
        $this->post(self::SITE.'/my-business/machines', $this->itemForm())->assertRedirect();
        $item = RentalItem::query()->sole();
        $this->post(self::SITE."/my-business/machines/{$item->id}/publish", ['published' => '1'])->assertSessionHasErrors('form'); // no unit yet
        $this->post(self::SITE."/my-business/machines/{$item->id}/units", ['code' => '<x>'])->assertSessionHasErrors('code');
        $this->post(self::SITE."/my-business/machines/{$item->id}/units", ['code' => 'W-01', 'serial' => 'SN-1'])->assertRedirect();
        $this->post(self::SITE."/my-business/machines/{$item->id}/units", ['code' => 'W-02'])->assertRedirect();
        $this->post(self::SITE."/my-business/machines/{$item->id}/publish", ['published' => '1'])->assertRedirect();
        $this->assertTrue((bool) $item->fresh()->published);
        [$u1, $u2] = RentalUnit::query()->orderBy('code')->pluck('id')->all();

        // Block W-02 for the coming days, then release it again.
        $this->post(self::SITE."/my-business/machine-units/{$u2}/blocks", ['kind' => 'maintenance', 'start_date' => $this->d(1), 'end_date' => $this->d(3), 'note' => 'Service'])->assertRedirect();
        $block = RentalBlock::query()->where('unit_id', $u2)->sole();
        $this->get(self::SITE."/my-business/machines/{$item->id}?lang=en")->assertOk()->assertSee('W-02')->assertSee('Service');
        $this->post(self::SITE."/my-business/machine-blocks/{$block->id}/release")->assertRedirect();
        $this->assertNotNull($block->fresh()->released_at);
        $this->post(self::SITE."/my-business/machine-units/{$u2}/log", ['kind' => 'repair', 'note' => 'New earth clamp'])->assertRedirect();
        $this->get(self::SITE."/my-business/machine-units/{$u2}?lang=si")->assertOk()->assertSee('New earth clamp')->assertSee(__('site.rt_log_repair', [], 'si'));

        // The customer books through the API; the provider works the booking on the website.
        $b = $this->postJson("/api/v1/rentals/{$item->id}/bookings", ['start_date' => $this->d(0), 'end_date' => $this->d(2), 'quantity' => 1,
            'site_district' => 'LK-12', 'site_area' => 'Ja-Ela', 'purpose' => 'Welding a gate frame on site', 'delivery' => true], $this->h($this->customer, true))->assertCreated()->json('id');
        $this->flushHeaders();
        $page = $this->get(self::SITE."/my-business/bookings/{$b}?lang=en")->assertOk()->assertSee('id="request-actions"', false)->assertSee('Welding a gate frame on site');
        $this->assertStringNotContainsString('+94700002402', $page->getContent());
        $this->post(self::SITE."/my-business/bookings/{$b}/accept")->assertRedirect();
        $this->post(self::SITE."/my-business/bookings/{$b}/handover", ['condition_note' => 'x'])->assertSessionHasErrors('condition_note');
        $this->post(self::SITE."/my-business/bookings/{$b}/handover", ['condition_note' => 'Working, minor scratches', 'accessories' => 'Cables, holder',
            'meter_reading' => '1520 h', 'deposit_received' => '10000'])->assertRedirect();
        $this->assertSame(['active', '10000.00'], [RentalBooking::query()->find($b)->status, RentalBooking::query()->find($b)->deposit_received]);

        $this->postJson("/api/v1/rental-bookings/{$b}/extension", ['end_date' => $this->d(3)], $this->h($this->customer))->assertOk();
        $this->flushHeaders();
        $this->get(self::SITE."/my-business/bookings/{$b}?lang=en")->assertSee('id="extension"', false);
        $this->post(self::SITE."/my-business/bookings/{$b}/extension-approve")->assertRedirect();
        $this->assertSame($this->d(3), RentalBooking::query()->find($b)->end_date->toDateString());

        $this->post(self::SITE."/my-business/bookings/{$b}/return", ['condition_note' => 'Cable damaged', 'meter_reading' => '1561 h'])->assertRedirect();
        $this->post(self::SITE."/my-business/bookings/{$b}/charges", ['kind' => 'damage', 'description' => 'Replace welding cable', 'amount' => '3500'])->assertRedirect();
        $this->post(self::SITE."/my-business/bookings/{$b}/complete", ['deposit_returned' => '6500'])->assertSessionHasErrors('form'); // charge still open
        $charge = RentalBooking::query()->find($b)->charges()->sole();
        $this->postJson("/api/v1/rental-charges/{$charge->id}/accept", [], $this->h($this->customer))->assertOk();
        $this->flushHeaders();
        $this->post(self::SITE."/my-business/bookings/{$b}/complete", ['deposit_returned' => '6500'])->assertRedirect();
        $this->assertSame(['completed', '6500.00'], [RentalBooking::query()->find($b)->status, RentalBooking::query()->find($b)->deposit_returned]);

        $this->assertSame('needs_check', RentalUnit::query()->find($u1)->status);
        $this->post(self::SITE."/my-business/machine-units/{$u1}/clear", ['note' => 'Cable replaced, tested'])->assertRedirect();
        $this->assertSame('available', RentalUnit::query()->find($u1)->status);
        $this->post(self::SITE."/my-business/bookings/{$b}/message", ['body' => 'Thank you'])->assertRedirect();
        $this->get(self::SITE."/my-business/bookings/{$b}?lang=ta")->assertOk()->assertSee('Thank you')->assertSee(__('site.rt_bstatus_completed', [], 'ta'));
    }

    public function test_decline_and_propose_other_dates(): void
    {
        $item = $this->postJson('/api/v1/me/rental-items', $this->itemForm(['delivery' => true, 'min_days' => 1, 'model' => null, 'rate_month' => null, 'rate_hour' => null]),
            $this->h($this->provider))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/rental-items/{$item}/units", ['code' => 'W-01'], $this->h($this->provider))->assertCreated();
        $this->postJson("/api/v1/me/rental-items/{$item}/publish", ['published' => true], $this->h($this->provider))->assertOk();
        $book = fn () => $this->postJson("/api/v1/rentals/{$item}/bookings", ['start_date' => $this->d(1), 'end_date' => $this->d(2), 'quantity' => 1,
            'site_district' => 'LK-12', 'purpose' => 'Welding a gate frame on site'], $this->h($this->customer, true))->assertCreated()->json('id');
        $b1 = $book();
        $this->flushHeaders();

        $this->signIn('+94700002401');
        $this->post(self::SITE."/my-business/bookings/{$b1}/propose", ['start_date' => $this->d(5), 'end_date' => $this->d(6)])->assertRedirect();
        $this->assertSame(['proposed', $this->d(5)], [RentalBooking::query()->find($b1)->status, RentalBooking::query()->find($b1)->proposed_start->toDateString()]);
        $this->get(self::SITE."/my-business/bookings/{$b1}?lang=en")->assertSee(__('site.rt_you_proposed', ['start' => $this->d(5), 'end' => $this->d(6)], 'en'));

        $b2 = $book();
        $this->flushHeaders();
        $this->post(self::SITE."/my-business/bookings/{$b2}/decline", ['reason' => 'Booked for maintenance'])->assertRedirect();
        $this->assertSame('declined', RentalBooking::query()->find($b2)->status);
        $this->get(self::SITE.'/my-business/bookings?lang=en')->assertOk()->assertSee(__('site.rt_bstatus_declined', [], 'en'));
    }

    public function test_other_providers_and_roles_cannot_reach_items_or_bookings(): void
    {
        $item = $this->postJson('/api/v1/me/rental-items', $this->itemForm(['delivery' => true, 'min_days' => 1, 'model' => null, 'rate_month' => null, 'rate_hour' => null]),
            $this->h($this->provider))->assertCreated()->json('id');
        $unit = $this->postJson("/api/v1/me/rental-items/{$item}/units", ['code' => 'W-01'], $this->h($this->provider))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/rental-items/{$item}/publish", ['published' => true], $this->h($this->provider))->assertOk();
        $b = $this->postJson("/api/v1/rentals/{$item}/bookings", ['start_date' => $this->d(1), 'end_date' => $this->d(2), 'quantity' => 1,
            'site_district' => 'LK-12', 'purpose' => 'Welding a gate frame on site'], $this->h($this->customer, true))->assertCreated()->json('id');
        $this->flushHeaders();

        $this->rentalProvider('+94700002403');
        $this->signIn('+94700002403');
        $this->get(self::SITE."/my-business/machines/{$item}")->assertNotFound();
        $this->post(self::SITE."/my-business/machines/{$item}", $this->itemForm(['title' => 'Taken over']))->assertNotFound();
        $this->post(self::SITE."/my-business/machines/{$item}/units", ['code' => 'X-1'])->assertNotFound();
        $this->post(self::SITE."/my-business/machine-units/{$unit}/status", ['status' => 'retired'])->assertNotFound();
        $this->post(self::SITE."/my-business/machine-units/{$unit}/blocks", ['kind' => 'manual', 'start_date' => $this->d(1), 'end_date' => $this->d(2)])->assertNotFound();
        $this->get(self::SITE."/my-business/bookings/{$b}")->assertNotFound();
        $this->post(self::SITE."/my-business/bookings/{$b}/accept")->assertNotFound();
        $this->post(self::SITE."/my-business/bookings/{$b}/message", ['body' => 'hi'])->assertNotFound();
        $this->assertSame(['Welding machine 300A', 'available', 'requested'], [RentalItem::query()->find($item)->title, RentalUnit::query()->find($unit)->status,
            RentalBooking::query()->find($b)->status]);
        $this->post(self::SITE.'/sign-out');

        $s = $this->person('+94700002404');
        $this->postJson("/api/v1/actors/{$s->personalActor->id}/roles", ['role' => 'MATERIAL_SUPPLIER'], $this->h($s, true))->assertSuccessful();
        $this->flushHeaders();
        $this->signIn('+94700002404');
        $this->get(self::SITE.'/my-business/machines')->assertNotFound();
        $this->get(self::SITE.'/my-business/bookings')->assertNotFound();
    }

    public function test_module_off_stops_new_machines_but_keeps_bookings_readable(): void
    {
        $this->signIn('+94700002401');
        $this->setModule('rentals', true, false);
        $this->get(self::SITE.'/my-business/machines/new')->assertNotFound();
        $this->post(self::SITE.'/my-business/machines', $this->itemForm())->assertNotFound();
        $this->get(self::SITE.'/my-business/machines')->assertOk();
        $this->get(self::SITE.'/my-business/bookings')->assertOk();
        $this->assertSame(0, RentalItem::query()->count());
    }
}
