<?php

namespace Tests\Feature\Rentals;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Rentals\Models\RentalBlock;
use App\Domain\Rentals\Models\RentalBooking;
use App\Domain\Rentals\Models\RentalUnit;
use App\Domain\Rentals\Support\RentalPricing;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-091 acceptance: equipment rental — listing, price, booking, no double booking, handover/return, charges, deposits. */
class RentalsTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase, StaffTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setModule('rentals', true, true);
        // Rental categories ship switched off (pilot); staff switch them on in Admin → Categories.
        Category::query()->where('module', 'rental')->update(['enabled' => true]);
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function d(int $days): string
    {
        return today('Asia/Colombo')->addDays($days)->toDateString();
    }

    private function rentalProvider(string $phone, bool $verified = true): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'TOOL_RENTAL_PROVIDER'], $this->h($u, true))->assertSuccessful();
        if ($verified) {
            ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'TOOL_RENTAL_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        }

        return $u;
    }

    /** @return array{0: string, 1: list<string>} item id and unit ids */
    private function listedItem(User $p, int $units = 2, array $over = []): array
    {
        $item = $this->postJson('/api/v1/me/rental-items', $over + [
            'category' => 'G.12', 'title' => 'Welding machine 300A', 'description' => 'Inverter welding machine with cables and holder.',
            'brand' => 'Lincoln', 'district' => 'LK-12', 'area' => 'Kadawatha', 'delivery' => true, 'operator' => 'optional',
            'rate_day' => '2500', 'rate_week' => '14000', 'deposit' => '10000', 'charges_note' => 'Late return: one day rate per day.', 'min_days' => 1,
        ], $this->h($p))->assertCreated()->assertJsonPath('published', false)->json('id');
        $ids = [];
        for ($i = 1; $i <= $units; $i++) {
            $ids[] = $this->postJson("/api/v1/me/rental-items/{$item}/units", ['code' => "W-0{$i}", 'serial' => "SN-SECRET-{$i}"], $this->h($p))->assertCreated()->json('id');
        }
        $this->postJson("/api/v1/me/rental-items/{$item}/publish", ['published' => true], $this->h($p))->assertOk()->assertJsonPath('published', true);

        return [$item, $ids];
    }

    private function book(User $c, string $item, int $from, int $to, int $qty = 1): string
    {
        return $this->postJson("/api/v1/rentals/{$item}/bookings", ['start_date' => $this->d($from), 'end_date' => $this->d($to), 'quantity' => $qty,
            'site_district' => 'LK-12', 'site_area' => 'Ja-Ela', 'purpose' => 'Welding a gate frame on site', 'delivery' => true], $this->h($c, true))
            ->assertCreated()->assertJsonPath('status', 'requested')->json('id');
    }

    public function test_pricing_uses_the_cheapest_mix_of_rates(): void
    {
        $this->assertSame(250000, RentalPricing::unitCents(1, 250000, 1400000, null));
        $this->assertSame(1400000, RentalPricing::unitCents(7, 250000, 1400000, null));
        $this->assertSame(1900000, RentalPricing::unitCents(9, 250000, 1400000, null));
        $this->assertSame(5000000 + 250000, RentalPricing::unitCents(31, 250000, 1400000, 5000000));
        $this->assertSame(6, RentalPricing::days(today(), today()->addDays(5)));
    }

    public function test_listing_rules_privacy_and_public_search(): void
    {
        $pending = $this->rentalProvider('+94700000801', false);
        $p = $this->rentalProvider('+94700000802');
        $stranger = $this->person('+94700000803');

        // A pending (unverified) provider prepares items but cannot publish; someone without the role cannot list.
        $this->postJson('/api/v1/me/rental-items', ['category' => 'G.12', 'title' => 'Welder', 'description' => 'A welding machine for rent.',
            'district' => 'LK-12', 'rate_day' => '2000'], $this->h($stranger))->assertForbidden()->assertJsonPath('error.code', 'rentals.not_provider');
        $draft = $this->postJson('/api/v1/me/rental-items', ['category' => 'G.12', 'title' => 'Welder', 'description' => 'A welding machine for rent.',
            'district' => 'LK-12', 'rate_day' => '2000'], $this->h($pending))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/rental-items/{$draft}/units", ['code' => 'A1'], $this->h($pending))->assertCreated();
        $this->postJson("/api/v1/me/rental-items/{$draft}/publish", ['published' => true], $this->h($pending))->assertForbidden()->assertJsonPath('error.code', 'rentals.not_verified');
        // Category must be a rental category; markup refused; no units → cannot publish.
        $this->postJson('/api/v1/me/rental-items', ['category' => 'C.12', 'title' => 'Gate', 'description' => 'Not a rental category.',
            'district' => 'LK-12', 'rate_day' => '2000'], $this->h($p))->assertStatus(422)->assertJsonPath('error.code', 'rentals.invalid_category');
        $this->postJson('/api/v1/me/rental-items', ['category' => 'G.12', 'title' => '<b>x</b>', 'description' => 'A welding machine.',
            'district' => 'LK-12', 'rate_day' => '2000'], $this->h($p))->assertStatus(422);
        $empty = $this->postJson('/api/v1/me/rental-items', ['category' => 'G.11', 'title' => 'Generator', 'description' => 'Diesel generator 10 kVA.',
            'district' => 'LK-12', 'rate_day' => '5000'], $this->h($p))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/rental-items/{$empty}/publish", ['published' => true], $this->h($p))->assertStatus(409)->assertJsonPath('error.code', 'rentals.no_units');
        [$item] = $this->listedItem($p);
        $this->postJson("/api/v1/me/rental-items/{$item}/units", ['code' => 'W-01'], $this->h($p))->assertStatus(409)->assertJsonPath('error.code', 'rentals.unit_code_taken');

        // Public: only the listed item; never serial numbers; availability and price before booking.
        $list = $this->getJson('/api/v1/rentals?category=G&district=LK-12&start='.$this->d(2).'&end='.$this->d(4))->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.available_units', 2)->assertJsonPath('data.0.rates.day', '2500.00');
        $this->assertStringNotContainsString('SN-SECRET', (string) $list->getContent());
        $this->assertStringNotContainsString('+9470000080', (string) $list->getContent());
        $show = $this->getJson("/api/v1/rentals/{$item}")->assertOk()->assertJsonMissingPath('units');
        $this->assertStringNotContainsString('SN-SECRET', (string) $show->getContent());
        $this->getJson("/api/v1/rentals/{$draft}")->assertNotFound();
        $this->getJson("/api/v1/rentals/{$item}/price?start={$this->d(1)}&end={$this->d(9)}&quantity=2")->assertOk()
            ->assertJsonPath('days', 9)->assertJsonPath('rental_amount', '38000.00')->assertJsonPath('deposit_amount', '20000.00')->assertJsonPath('available_units', 2);
        $this->getJson("/api/v1/rentals/{$item}/price?start={$this->d(-1)}&end={$this->d(2)}&quantity=1")->assertStatus(422)->assertJsonPath('error.code', 'rentals.invalid_dates');
        // The owner sees serials; another profile cannot read or change the item.
        $this->getJson("/api/v1/me/rental-items/{$item}", $this->h($p))->assertOk()->assertJsonPath('units.0.serial', 'SN-SECRET-1');
        $this->getJson("/api/v1/me/rental-items/{$item}", $this->h($pending))->assertNotFound();

        // Module off: no new listings, but reading still works.
        $this->setModule('rentals', true, false);
        $this->postJson('/api/v1/me/rental-items', ['category' => 'G.12', 'title' => 'Welder 2', 'description' => 'Another welding machine.',
            'district' => 'LK-12', 'rate_day' => '2000'], $this->h($p))->assertForbidden();
        $this->getJson("/api/v1/me/rental-items/{$item}", $this->h($p))->assertOk();
    }

    public function test_booking_never_double_books_a_unit(): void
    {
        $p = $this->rentalProvider('+94700000811');
        $c1 = $this->person('+94700000812');
        $c2 = $this->person('+94700000813');
        [$item] = $this->listedItem($p, 1);

        // Own item and too many units are refused.
        $this->postJson("/api/v1/rentals/{$item}/bookings", ['start_date' => $this->d(3), 'end_date' => $this->d(5), 'quantity' => 1,
            'site_district' => 'LK-12', 'purpose' => 'Testing my own item'], $this->h($p, true))->assertStatus(409)->assertJsonPath('error.code', 'rentals.own_item');
        $this->postJson("/api/v1/rentals/{$item}/bookings", ['start_date' => $this->d(3), 'end_date' => $this->d(5), 'quantity' => 2,
            'site_district' => 'LK-12', 'purpose' => 'Need two machines'], $this->h($c1, true))->assertStatus(409)->assertJsonPath('error.code', 'rentals.not_available');

        $b1 = $this->book($c1, $item, 3, 5);
        $b2 = $this->book($c2, $item, 4, 6);  // overlaps, still allowed as a request
        $this->getJson("/api/v1/rental-bookings/{$b1}", $this->h($c2))->assertNotFound();
        $this->postJson("/api/v1/rental-bookings/{$b1}/accept", [], $this->h($c1, true))->assertForbidden()->assertJsonPath('error.code', 'rentals.not_provider');

        $this->postJson("/api/v1/rental-bookings/{$b1}/accept", [], $this->h($p, true))->assertOk()->assertJsonPath('status', 'confirmed')->assertJsonPath('units', ['W-01']);
        $this->postJson("/api/v1/rental-bookings/{$b2}/accept", [], $this->h($p, true))->assertStatus(409)->assertJsonPath('error.code', 'rentals.not_available');
        $this->getJson("/api/v1/rentals/{$item}/price?start={$this->d(5)}&end={$this->d(5)}&quantity=1")->assertJsonPath('available_units', 0);

        // The database itself refuses an overlapping live block for the same unit.
        $unit = RentalUnit::query()->where('item_id', $item)->sole();
        try {
            DB::transaction(fn () => DB::table('rental_blocks')->insert(['id' => (string) Str::uuid(), 'unit_id' => $unit->id, 'kind' => 'manual',
                'start_date' => $this->d(5), 'end_date' => $this->d(8), 'created_at' => now(), 'updated_at' => now()]));
            $this->fail('overlap must be refused');
        } catch (QueryException $e) {
            $this->assertSame('23P01', $e->errorInfo[0]);
        }
        // Manual blocks go through the same check.
        $this->postJson("/api/v1/rental-units/{$unit->id}/blocks", ['kind' => 'manual', 'start_date' => $this->d(4), 'end_date' => $this->d(4)], $this->h($p))
            ->assertStatus(409)->assertJsonPath('error.code', 'rentals.dates_taken');
        $block = $this->postJson("/api/v1/rental-units/{$unit->id}/blocks", ['kind' => 'maintenance', 'start_date' => $this->d(10), 'end_date' => $this->d(11)], $this->h($p))->assertCreated()->json('id');
        $this->deleteJson("/api/v1/rental-blocks/{$block}", [], $this->h($c1))->assertForbidden();
        $otherProvider = $this->rentalProvider('+94700000814');
        $this->deleteJson("/api/v1/rental-blocks/{$block}", [], $this->h($otherProvider))->assertNotFound();
        $this->patchJson("/api/v1/rental-units/{$unit->id}", ['condition_note' => 'x'], $this->h($otherProvider))->assertNotFound();
        $this->deleteJson("/api/v1/rental-blocks/{$block}", [], $this->h($p))->assertNoContent();
        // A booked unit cannot be retired.
        $this->patchJson("/api/v1/rental-units/{$unit->id}", ['status' => 'retired'], $this->h($p))->assertStatus(409)->assertJsonPath('error.code', 'rentals.unit_booked');

        // Customer cancels → the unit is free again and the other request could be accepted.
        $this->postJson("/api/v1/rental-bookings/{$b1}/cancel", ['reason' => 'Plans changed'], $this->h($c1))->assertOk()->assertJsonPath('status', 'cancelled')->assertJsonPath('cancelled_by', 'customer');
        $this->postJson("/api/v1/rental-bookings/{$b2}/accept", [], $this->h($p, true))->assertOk()->assertJsonPath('status', 'confirmed');
        $this->assertSame(1, RentalBlock::query()->whereNull('released_at')->count());
    }

    public function test_propose_decline_and_expiry(): void
    {
        $p = $this->rentalProvider('+94700000821');
        $c = $this->person('+94700000822');
        [$item] = $this->listedItem($p, 1);

        $b = $this->book($c, $item, 3, 4);
        $this->postJson("/api/v1/rental-bookings/{$b}/propose", ['start_date' => $this->d(6), 'end_date' => $this->d(8)], $this->h($p))
            ->assertOk()->assertJsonPath('status', 'proposed')->assertJsonPath('proposed_start', $this->d(6));
        $this->postJson("/api/v1/rental-bookings/{$b}/accept-proposal", [], $this->h($c, true))->assertOk()
            ->assertJsonPath('status', 'confirmed')->assertJsonPath('start_date', $this->d(6))->assertJsonPath('rental_amount', '7500.00');

        $b2 = $this->book($c, $item, 20, 21);
        $this->postJson("/api/v1/rental-bookings/{$b2}/decline", ['reason' => 'Machine is away'], $this->h($p))->assertOk()->assertJsonPath('status', 'declined');
        $this->postJson("/api/v1/rental-bookings/{$b2}/cancel", [], $this->h($c))->assertStatus(409);

        $b3 = $this->book($c, $item, 30, 31);
        $this->travel(49)->hours();
        $this->artisan('ironworks:requests-expire')->assertSuccessful();
        $this->assertSame('expired', RentalBooking::query()->find($b3)->status);
        $this->postJson("/api/v1/rental-bookings/{$b3}/accept", [], $this->h($p, true))->assertStatus(409);
        $this->assertDatabaseHas('notifications', ['actor_id' => $p->personalActor->id, 'kind' => 'rental_request']);
        $this->assertDatabaseHas('notifications', ['actor_id' => $c->personalActor->id, 'kind' => 'rental_update']);
    }

    public function test_handover_return_charges_deposit_and_unit_check(): void
    {
        $p = $this->rentalProvider('+94700000831');
        $c = $this->person('+94700000832');
        [$item, $units] = $this->listedItem($p, 1);
        $b = $this->book($c, $item, 0, 2);
        $this->postJson("/api/v1/rental-bookings/{$b}/acknowledge", [], $this->h($c))->assertStatus(409);
        $this->postJson("/api/v1/rental-bookings/{$b}/handover", ['condition_note' => 'Good'], $this->h($p))->assertStatus(409); // not confirmed yet
        $this->postJson("/api/v1/rental-bookings/{$b}/accept", [], $this->h($p, true))->assertOk();

        $this->postJson("/api/v1/rental-bookings/{$b}/handover", ['condition_note' => 'Working, minor scratches', 'accessories' => 'Cables, holder',
            'meter_reading' => '1520 h', 'deposit_received' => '10000'], $this->h($c))->assertForbidden();
        $this->postJson("/api/v1/rental-bookings/{$b}/handover", ['condition_note' => 'Working, minor scratches', 'accessories' => 'Cables, holder',
            'meter_reading' => '1520 h', 'deposit_received' => '10000'], $this->h($p))->assertOk()->assertJsonPath('status', 'active')
            ->assertJsonPath('records.0.units', ['W-01'])->assertJsonPath('deposit_received', '10000.00');
        $this->postJson("/api/v1/rental-bookings/{$b}/acknowledge", ['note' => 'Agreed'], $this->h($c))->assertOk()->assertJsonPath('records.0.customer_note', 'Agreed');

        // Extension: refused when someone else has the unit on those days, approved otherwise.
        $other = $this->person('+94700000833');
        $ob = $this->book($other, $item, 4, 5);
        $this->postJson("/api/v1/rental-bookings/{$ob}/accept", [], $this->h($p, true))->assertOk();
        $this->postJson("/api/v1/rental-bookings/{$b}/extension", ['end_date' => $this->d(4)], $this->h($c))->assertOk()->assertJsonPath('extension_end', $this->d(4));
        $this->postJson("/api/v1/rental-bookings/{$b}/extension-approve", [], $this->h($p))->assertStatus(409)->assertJsonPath('error.code', 'rentals.extension_not_available');
        $this->postJson("/api/v1/rental-bookings/{$b}/extension-decline", [], $this->h($p))->assertOk()->assertJsonPath('extension_end', null);
        $this->postJson("/api/v1/rental-bookings/{$b}/extension", ['end_date' => $this->d(3)], $this->h($c))->assertOk();
        $this->postJson("/api/v1/rental-bookings/{$b}/extension-approve", [], $this->h($p))->assertOk()->assertJsonPath('end_date', $this->d(3))->assertJsonPath('rental_amount', '10000.00');

        // Return: the unit waits for a check before it can be rented again.
        $this->postJson("/api/v1/rental-bookings/{$b}/return", ['condition_note' => 'Cable damaged', 'meter_reading' => '1561 h'], $this->h($p))->assertOk()->assertJsonPath('status', 'returned');
        $this->assertSame('needs_check', RentalUnit::query()->find($units[0])->status);
        $this->patchJson("/api/v1/rental-units/{$units[0]}", ['status' => 'available'], $this->h($p))->assertStatus(409)->assertJsonPath('error.code', 'rentals.unit_needs_check');

        // Itemised charges: the customer accepts or disputes each one (a reason is needed to dispute).
        $c1 = $this->postJson("/api/v1/rental-bookings/{$b}/charges", ['kind' => 'damage', 'description' => 'Replace welding cable', 'amount' => '3500'], $this->h($p))->assertOk()->json('charges.0.id');
        $c2 = $this->postJson("/api/v1/rental-bookings/{$b}/charges", ['kind' => 'late', 'description' => 'Returned late', 'amount' => '2500'], $this->h($p))->assertOk()->json('charges.1.id');
        $this->postJson("/api/v1/rental-bookings/{$b}/complete", ['deposit_returned' => '6500'], $this->h($p))->assertStatus(409)->assertJsonPath('error.code', 'rentals.charges_open');
        $this->postJson("/api/v1/rental-charges/{$c1}/accept", [], $this->h($p))->assertNotFound();
        $this->postJson("/api/v1/rental-charges/{$c1}/accept", [], $this->h($c))->assertOk()->assertJsonPath('status', 'accepted');
        $this->postJson("/api/v1/rental-charges/{$c2}/dispute", [], $this->h($c))->assertStatus(422);
        $this->postJson("/api/v1/rental-charges/{$c2}/dispute", ['note' => 'I returned it on time'], $this->h($c))->assertOk()->assertJsonPath('status', 'disputed');
        $this->postJson("/api/v1/rental-charges/{$c1}/accept", [], $this->h($c))->assertStatus(409);

        // Deposit: only recorded; never more returned than received; the amount must be stated.
        $this->postJson("/api/v1/rental-bookings/{$b}/complete", [], $this->h($p))->assertStatus(422)->assertJsonPath('error.code', 'rentals.deposit_return_required');
        $this->postJson("/api/v1/rental-bookings/{$b}/complete", ['deposit_returned' => '10000.01'], $this->h($p))->assertStatus(422);
        $this->postJson("/api/v1/rental-bookings/{$b}/complete", ['deposit_returned' => '6500'], $this->h($p))->assertOk()
            ->assertJsonPath('status', 'completed')->assertJsonPath('deposit_returned', '6500.00');

        $this->postJson("/api/v1/rental-units/{$units[0]}/clear", ['note' => 'Cable replaced, tested'], $this->h($c))->assertForbidden();
        $this->postJson("/api/v1/rental-units/{$units[0]}/clear", ['note' => 'Cable replaced, tested'], $this->h($p))->assertOk()->assertJsonPath('status', 'available');
        $this->getJson("/api/v1/rental-units/{$units[0]}/log", $this->h($p))->assertOk()->assertJsonPath('data.0.kind', 'check');
        $this->assertDatabaseHas('audit_events', ['action' => 'rental.charge_disputed']);
    }

    public function test_messages_lists_and_authorization(): void
    {
        $p = $this->rentalProvider('+94700000841');
        $c = $this->person('+94700000842');
        $x = $this->person('+94700000843');
        [$item] = $this->listedItem($p, 1);
        $b = $this->book($c, $item, 3, 4);

        $this->postJson("/api/v1/rental-bookings/{$b}/messages", ['body' => 'Can you deliver at 8am?'], $this->h($c))->assertCreated()->assertJsonPath('mine', true);
        $this->getJson("/api/v1/rental-bookings/{$b}/messages", $this->h($p))->assertOk()->assertJsonPath('data.0.mine', false);
        $this->getJson("/api/v1/rental-bookings/{$b}/messages", $this->h($x))->assertNotFound();
        $this->postJson("/api/v1/rental-bookings/{$b}/messages", ['body' => 'hi'], $this->h($x))->assertNotFound();
        $this->getJson('/api/v1/rental-bookings?as=provider', $this->h($p))->assertOk()->assertJsonPath('data.0.side', 'provider');
        $this->getJson('/api/v1/rental-bookings', $this->h($c))->assertOk()->assertJsonPath('data.0.id', $b);
        $this->getJson('/api/v1/rental-bookings', $this->h($x))->assertOk()->assertJsonCount(0, 'data');
        // Wrong profile header, signed out, suspended provider.
        $this->getJson("/api/v1/rental-bookings/{$b}", $this->as($c) + ['X-Actor-Id' => $p->personalActor->id])->assertNotFound();
        $this->getJson('/api/v1/rental-bookings')->assertUnauthorized();
        Actor::query()->whereKey($p->personalActor->id)->update(['status' => 'suspended', 'suspended_at' => now()]);
        $this->postJson("/api/v1/rental-bookings/{$b}/accept", [], $this->h($p, true))->assertForbidden();
        $this->getJson('/api/v1/rentals')->assertJsonPath('meta.total', 0); // suspended provider's items disappear
    }

    public function test_staff_can_hide_an_item_and_never_see_serials(): void
    {
        $p = $this->rentalProvider('+94700000851');
        [$item] = $this->listedItem($p, 1);
        $mod = app(StaffAccountService::class)->create('mod@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]);
        $mod->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();
        $now = now()->getTimestamp();
        $as = fn (bool $step) => $this->flushSession()->withSession([Auth::guard('staff')->getName() => $mod->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now] + ($step ? ['staff.step_up_at' => $now] : []));

        $page = $as(true)->get(self::ADMIN.'/rentals')->assertOk()->assertSee('Welding machine 300A');
        $this->assertStringNotContainsString('SN-SECRET', (string) $page->getContent());
        $as(false)->post(self::ADMIN."/rentals/items/{$item}/hide", ['hide' => 1, 'reason' => 'Misleading photos']);
        $this->getJson("/api/v1/rentals/{$item}")->assertOk(); // step-up required
        $as(true)->post(self::ADMIN."/rentals/items/{$item}/hide", ['hide' => 1, 'reason' => 'Misleading photos'])->assertSessionHas('status');
        $this->getJson("/api/v1/rentals/{$item}")->assertNotFound();
        $this->getJson("/api/v1/me/rental-items/{$item}", $this->h($p))->assertJsonPath('hidden_reason', 'Misleading photos');
        $as(true)->get(self::ADMIN.'/rentals?tab=bookings&status=requested')->assertOk();
        $as(true)->get(self::ADMIN.'/rentals?tab=disputes')->assertOk();
    }
}
