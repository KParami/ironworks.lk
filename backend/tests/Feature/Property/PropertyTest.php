<?php

namespace Tests\Feature\Property;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Property\Models\PropertyListing;
use App\Domain\Property\Services\PropertyService;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-081 acceptance (WH-01…05, WH-07/08): listings, moderation, approximate location, inquiries, viewings, expiry. */
class PropertyTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase, StaffTestHelpers;

    private const EXACT_LAT = 7.093411;

    private const EXACT_LNG = 79.993256;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        $this->setModule('property', true, true);
        Category::query()->where('module', 'property')->update(['enabled' => true]);
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function owner(string $phone, bool $verified = true): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'PROPERTY_PROVIDER'], $this->h($u, true))->assertSuccessful();
        if ($verified) {
            ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'PROPERTY_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        }

        return $u;
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'category' => 'J.01', 'for_rent' => true, 'for_lease' => true, 'title' => 'Warehouse near Ja-Ela junction',
            'description' => 'Clear-span warehouse with two loading bays and a 20 ft access road.', 'district' => 'LK-12', 'town' => 'Ja-Ela',
            'lat' => self::EXACT_LAT, 'lng' => self::EXACT_LNG, 'exact_address' => 'No. 12, Industrial Road, Ja-Ela',
            'floor_area' => '12000', 'area_unit' => 'sqft', 'truck_access' => true, 'loading_docks' => 2, 'three_phase' => true, 'power_kva' => 100,
            'available_from' => '2027-03-15', 'price_period' => 'month', 'rent' => '450000', 'deposit' => '900000', 'advance' => '450000',
        ];
    }

    private function staff(): void
    {
        $mod = app(StaffAccountService::class)->create('mod@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]);
        $mod->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();
        $now = now()->getTimestamp();
        $this->withSession([Auth::guard('staff')->getName() => $mod->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
    }

    /** Create, submit and approve a listing; returns its id. */
    private function published(User $o, array $over = []): string
    {
        $id = $this->postJson('/api/v1/me/property-listings', $this->payload($over), $this->h($o))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/property-listings/{$id}/submit", [], $this->h($o))->assertOk();
        app(PropertyService::class)->moderate(app(StaffAccountService::class)->create('m'.Str::random(6).'@example.test', 'M', self::phrase(), [StaffRole::Moderator]), $id, 'approve', null);

        return $id;
    }

    public function test_listing_lifecycle_moderation_and_privacy_of_location(): void
    {
        $pending = $this->owner('+94700000951', false);
        $o = $this->owner('+94700000952');
        $x = $this->person('+94700000953');

        $this->postJson('/api/v1/me/property-listings', $this->payload(), $this->h($x))->assertForbidden()->assertJsonPath('error.code', 'property.not_provider');
        $this->postJson('/api/v1/me/property-listings', $this->payload(['category' => 'G.01']), $this->h($o))->assertStatus(422)->assertJsonPath('error.code', 'property.invalid_category');
        $this->postJson('/api/v1/me/property-listings', $this->payload(['for_rent' => false, 'for_lease' => false]), $this->h($o))->assertStatus(422)->assertJsonPath('error.code', 'property.purpose_required');
        $this->postJson('/api/v1/me/property-listings', $this->payload(['rent' => null]), $this->h($o))->assertStatus(422)->assertJsonPath('error.code', 'property.rent_required');
        $this->postJson('/api/v1/me/property-listings', $this->payload(['lat' => 12.5]), $this->h($o))->assertStatus(422);
        $this->postJson('/api/v1/me/property-listings', $this->payload(['title' => '<script>x</script> warehouse']), $this->h($o))->assertStatus(422);

        // A pending (unverified) owner may prepare a draft but not submit it.
        $draft = $this->postJson('/api/v1/me/property-listings', $this->payload(), $this->h($pending))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/property-listings/{$draft}/submit", [], $this->h($pending))->assertForbidden()->assertJsonPath('error.code', 'property.not_verified');

        $id = $this->postJson('/api/v1/me/property-listings', $this->payload(), $this->h($o))->assertCreated()
            ->assertJsonPath('status', 'draft')->assertJsonPath('exact_address', 'No. 12, Industrial Road, Ja-Ela')->assertJsonPath('exact_point.lat', self::EXACT_LAT)->json('id');
        // The exact address and point are encrypted at rest.
        $raw = DB::table('property_listings')->where('id', $id)->first();
        $this->assertStringNotContainsString('Industrial Road', (string) $raw->exact_address);
        $this->assertStringNotContainsString('7.0934', (string) $raw->exact_point);

        // Not public until approved.
        $this->getJson("/api/v1/properties/{$id}")->assertNotFound();
        $this->putJson("/api/v1/me/property-listings/{$id}", $this->payload(), $this->h($pending))->assertNotFound();
        $this->postJson("/api/v1/me/property-listings/{$id}/submit", [], $this->h($o))->assertOk()->assertJsonPath('status', 'submitted');

        $this->staff();
        $this->get(self::ADMIN.'/property')->assertOk()->assertSee('Warehouse near Ja-Ela junction')->assertDontSee('Industrial Road');
        $this->post(self::ADMIN."/property/{$id}/changes", ['note' => ''])->assertSessionHasErrors();
        $this->post(self::ADMIN."/property/{$id}/changes", ['note' => 'Please add the clear height.'])->assertSessionHas('status');
        $this->getJson("/api/v1/me/property-listings/{$id}", $this->h($o))->assertJsonPath('status', 'changes_requested')->assertJsonPath('staff_note', 'Please add the clear height.');
        $this->putJson("/api/v1/me/property-listings/{$id}", $this->payload(['clear_height_m' => '9.5']), $this->h($o))->assertOk();
        $this->postJson("/api/v1/me/property-listings/{$id}/submit", [], $this->h($o))->assertOk();
        $this->post(self::ADMIN."/property/{$id}/approve")->assertSessionHas('status');
        $this->assertDatabaseHas('notifications', ['actor_id' => $o->personalActor->id, 'kind' => 'property_update']);

        // Public: approximate point only, never the exact address or coordinates (WH-08), in all three languages.
        foreach (['en', 'si', 'ta'] as $l) {
            $res = $this->getJson("/api/v1/properties/{$id}", ['Accept-Language' => $l])->assertOk()->assertJsonPath('approx_point.approximate', true)
                ->assertJsonMissingPath('exact_address')->assertJsonMissingPath('exact_point')->assertJsonMissingPath('status');
            $body = (string) $res->getContent();
            $this->assertStringNotContainsString('Industrial Road', $body);
            $this->assertStringNotContainsString('7.0934', $body);
            $this->assertStringNotContainsString('79.9932', $body);
            $this->assertNotSame(self::EXACT_LAT, $res->json('approx_point.lat'));
            $this->assertEqualsWithDelta(self::EXACT_LAT, $res->json('approx_point.lat'), 0.03);
            $this->getJson('/api/v1/properties?district=LK-12&purpose=lease&three_phase=1', ['Accept-Language' => $l])->assertOk()->assertJsonPath('data.0.id', $id);
        }
        $this->getJson('/api/v1/properties/'.$id)->assertJsonPath('price.upfront_known', '1350000.00')->assertJsonPath('price.service_charge', null);
        $this->getJson('/api/v1/properties?max_rent=400000&period=month')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/properties?min_area=20000')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/properties?q=Ja-Ela')->assertJsonCount(1, 'data');

        // Editing a published listing sends it back to review.
        $this->putJson("/api/v1/me/property-listings/{$id}", $this->payload(['rent' => '420000']), $this->h($o))->assertOk()->assertJsonPath('status', 'submitted');
        $this->getJson("/api/v1/properties/{$id}")->assertNotFound();
        $this->post(self::ADMIN."/property/{$id}/approve")->assertSessionHas('status');
        $this->post(self::ADMIN."/property/{$id}/pause", ['note' => 'Reported as duplicate'])->assertSessionHas('status');
        $this->getJson("/api/v1/properties/{$id}")->assertNotFound();
        $this->post(self::ADMIN."/property/{$id}/unpause")->assertSessionHas('status');
        $this->getJson("/api/v1/properties/{$id}")->assertOk();

        // Switched off: no public search.
        $this->setModule('property', false, false);
        $this->getJson('/api/v1/properties')->assertStatus(403);
    }

    public function test_inquiries_viewings_and_address_disclosure(): void
    {
        $o = $this->owner('+94700000961');
        $o2 = $this->owner('+94700000962');
        $s = $this->person('+94700000963');
        $s2 = $this->person('+94700000964');
        $id = $this->published($o);

        $this->postJson("/api/v1/properties/{$id}/inquiries", ['purpose' => 'rent', 'intended_use' => 'Storage'], $this->h($o, true))->assertStatus(409)->assertJsonPath('error.code', 'property.own_listing');
        $i = $this->postJson("/api/v1/properties/{$id}/inquiries", ['purpose' => 'lease', 'area_needed' => '10000', 'move_in' => '2027-04-01', 'duration_months' => 24,
            'budget' => '430000', 'intended_use' => 'Storage of steel sections', 'message' => 'Is the yard lit at night?'], $this->h($s, true))->assertCreated()
            ->assertJsonPath('exact_address', null)->json('id');
        $this->postJson("/api/v1/properties/{$id}/inquiries", ['purpose' => 'lease', 'intended_use' => 'Storage'], $this->h($s, true))->assertStatus(409)->assertJsonPath('error.code', 'property.inquiry_exists');
        $this->assertDatabaseHas('notifications', ['actor_id' => $o->personalActor->id, 'kind' => 'property_inquiry']);

        // Only the two sides can see the inquiry.
        $this->getJson("/api/v1/property-inquiries/{$i}", $this->h($s2))->assertNotFound();
        $this->getJson("/api/v1/property-inquiries/{$i}", $this->h($o2))->assertNotFound();
        $this->getJson('/api/v1/me/property-inquiries/received', $this->h($o))->assertJsonCount(1, 'data')->assertJsonPath('data.0.side', 'owner')->assertJsonMissingPath('data.0.exact_address');
        $this->postJson("/api/v1/property-inquiries/{$i}/answer", ['text' => 'Yes, floodlights all night.'], $this->h($s))->assertForbidden();
        $this->postJson("/api/v1/property-inquiries/{$i}/answer", ['text' => ''], $this->h($o))->assertStatus(422);
        $this->postJson("/api/v1/property-inquiries/{$i}/answer", ['text' => 'Yes, floodlights all night.'], $this->h($o))->assertOk()->assertJsonPath('status', 'answered');
        $this->getJson("/api/v1/property-inquiries/{$i}/messages", $this->h($s))->assertJsonPath('data.0.body', 'Yes, floodlights all night.');
        $this->getJson("/api/v1/property-inquiries/{$i}/messages", $this->h($s2))->assertNotFound();

        // Viewing: seeker proposes, owner offers another time, seeker confirms → exact address visible to that seeker only.
        $this->postJson("/api/v1/property-inquiries/{$i}/viewings", ['starts_at' => '2027-03-01T09:30:00+05:30'], $this->h($s))->assertStatus(422);
        $v = $this->postJson("/api/v1/property-inquiries/{$i}/viewings", ['starts_at' => '2027-03-05T10:00:00+05:30', 'minutes' => 60], $this->h($s))->assertCreated()->json('id');
        $this->postJson("/api/v1/property-inquiries/{$i}/viewings", ['starts_at' => '2027-03-06T10:00:00+05:30'], $this->h($s))->assertStatus(409)->assertJsonPath('error.code', 'property.viewing_exists');
        $this->postJson("/api/v1/property-viewings/{$v}/confirm", [], $this->h($s))->assertStatus(409);       // proposer cannot confirm own proposal
        $this->postJson("/api/v1/property-viewings/{$v}/alternative", ['starts_at' => '2027-03-05T14:00:00+05:30'], $this->h($o))->assertOk()->assertJsonPath('proposed_by', 'owner');
        $this->getJson("/api/v1/property-inquiries/{$i}", $this->h($s))->assertJsonPath('exact_address', null);
        $this->postJson("/api/v1/property-viewings/{$v}/confirm", [], $this->h($s))->assertOk()->assertJsonPath('status', 'confirmed');
        $this->getJson("/api/v1/property-inquiries/{$i}", $this->h($s))->assertJsonPath('exact_address', 'No. 12, Industrial Road, Ja-Ela');

        // A second seeker cannot get a confirmed viewing overlapping the first one (exclusive viewings).
        $i2 = $this->postJson("/api/v1/properties/{$id}/inquiries", ['purpose' => 'rent', 'intended_use' => 'Workshop'], $this->h($s2, true))->assertCreated()->json('id');
        $this->getJson("/api/v1/property-inquiries/{$i2}", $this->h($s2))->assertJsonPath('exact_address', null);
        $v2 = $this->postJson("/api/v1/property-inquiries/{$i2}/viewings", ['starts_at' => '2027-03-05T14:30:00+05:30', 'minutes' => 30], $this->h($s2))->assertCreated()->json('id');
        $this->postJson("/api/v1/property-viewings/{$v2}/confirm", [], $this->h($o))->assertStatus(409)->assertJsonPath('error.code', 'property.slot_taken');
        try {
            DB::transaction(fn () => DB::table('property_viewings')->where('id', $v2)->update(['status' => 'confirmed']));
            $this->fail('overlap must be refused');
        } catch (QueryException $e) {
            $this->assertSame('23P01', $e->errorInfo[0]);
        }
        // Address disclosure by the owner is explicit and logged.
        $this->postJson("/api/v1/property-inquiries/{$i2}/share_address", [], $this->h($o))->assertOk();
        $this->getJson("/api/v1/property-inquiries/{$i2}", $this->h($s2))->assertJsonPath('exact_address', 'No. 12, Industrial Road, Ja-Ela');
        $this->assertDatabaseHas('audit_events', ['action' => 'property.inquiry_share_address']);

        // Cancelling releases the slot; completion only after the start time and only by the owner.
        $this->postJson("/api/v1/property-viewings/{$v}/cancel", [], $this->h($s))->assertStatus(422);
        $this->postJson("/api/v1/property-viewings/{$v}/completed", [], $this->h($o))->assertStatus(409);
        $this->postJson("/api/v1/property-viewings/{$v}/cancel", ['reason' => 'Truck broke down'], $this->h($s))->assertOk()->assertJsonPath('cancelled_by', 'seeker');
        $this->postJson("/api/v1/property-viewings/{$v2}/confirm", [], $this->h($o))->assertOk();
        $this->travelTo(Carbon::parse('2027-03-05 15:30', 'Asia/Colombo'));
        $this->postJson("/api/v1/property-viewings/{$v2}/no_show", [], $this->h($s2))->assertStatus(409);
        $this->postJson("/api/v1/property-viewings/{$v2}/completed", [], $this->h($o))->assertOk()->assertJsonPath('status', 'completed');

        // Declining closes the inquiry; the seeker can no longer message.
        $this->postJson("/api/v1/property-inquiries/{$i}/decline", ['text' => 'Leased to another party'], $this->h($o))->assertOk()->assertJsonPath('status', 'declined');
        $this->postJson("/api/v1/property-inquiries/{$i}/messages", ['body' => 'Hello?'], $this->h($s))->assertStatus(409);

        // Favourites.
        $this->putJson("/api/v1/properties/{$id}/favorite", [], $this->h($s))->assertOk();
        $this->getJson('/api/v1/me/property-favorites', $this->h($s))->assertJsonCount(1, 'data');
        $this->deleteJson("/api/v1/properties/{$id}/favorite", [], $this->h($s))->assertOk();
        $this->getJson('/api/v1/me/property-favorites', $this->h($s))->assertJsonCount(0, 'data');
    }

    public function test_reconfirmation_expiry_and_unverified_owner_hidden(): void
    {
        $o = $this->owner('+94700000971');
        $id = $this->published($o);
        $this->assertSame('2027-03-31', PropertyListing::query()->find($id)->expires_at->setTimezone('Asia/Colombo')->toDateString());

        $this->travelTo(Carbon::parse('2027-03-29 09:00', 'Asia/Colombo'));
        $this->assertSame(['expired' => 0, 'reminded' => 1, 'viewings' => 0], app(PropertyService::class)->expire());
        $this->postJson("/api/v1/me/property-listings/{$id}/reconfirm", [], $this->h($o))->assertOk();
        $this->assertSame('2027-04-28', PropertyListing::query()->find($id)->expires_at->setTimezone('Asia/Colombo')->toDateString());

        $this->travelTo(Carbon::parse('2027-04-29 09:00', 'Asia/Colombo'));
        $this->artisan('ironworks:requests-expire')->expectsOutputToContain('Property listings expired: 1')->assertSuccessful();
        $this->getJson("/api/v1/properties/{$id}")->assertNotFound();
        $this->postJson("/api/v1/me/property-listings/{$id}/reconfirm", [], $this->h($o))->assertStatus(409);
        $this->postJson("/api/v1/me/property-listings/{$id}/submit", [], $this->h($o))->assertOk()->assertJsonPath('status', 'submitted');

        // If the owner's authority is withdrawn, the listing disappears from search.
        $id2 = $this->published($o, ['title' => 'Second warehouse in Wattala']);
        ActorRole::query()->where('actor_id', $o->personalActor->id)->update(['status' => ActorRole::STATUS_PENDING_VERIFICATION]);
        $this->getJson("/api/v1/properties/{$id2}")->assertNotFound();
        $this->getJson('/api/v1/properties')->assertJsonCount(0, 'data');
    }

    public function test_radius_search_compare_and_saved_search_alerts(): void
    {
        $o = $this->owner('+94700000961');
        $s = $this->person('+94700000962');
        $jaEla = $this->published($o);
        $galle = $this->published($o, ['title' => 'Factory floor in Galle', 'district' => 'LK-31', 'town' => 'Galle', 'lat' => 6.0535, 'lng' => 80.2210, 'exact_address' => 'Galle road']);

        // Radius search uses the public, coarsened points; all three values are needed together.
        $this->getJson('/api/v1/properties?lat=7.05&lng=79.95&radius_km=20')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $jaEla);
        $this->getJson('/api/v1/properties?lat=7.05&lng=79.95&radius_km=200&sort=distance')->assertStatus(422);
        $this->getJson('/api/v1/properties?lat=7.05&lng=79.95&radius_km=100&sort=distance')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/properties?lat=7.05&radius_km=20')->assertStatus(422);
        $this->getJson('/api/v1/properties?lat=6.06&lng=80.22&radius_km=100&sort=distance')->assertOk()->assertJsonPath('data.0.id', $galle);

        // Compare: up to four, order kept, hidden or unknown ids skipped.
        $this->getJson("/api/v1/properties/compare?ids[]={$galle}&ids[]={$jaEla}&ids[]=00000000-0000-4000-8000-000000000000")->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $galle)->assertJsonMissingPath('data.0.exact_address');
        $five = implode('&', array_map(fn () => 'ids[]='.Str::uuid(), range(1, 5)));
        $this->getJson("/api/v1/properties/compare?{$five}")->assertStatus(422);

        // Saved searches: validation, own only, limit.
        $this->postJson('/api/v1/me/saved-searches', ['name' => 'Gampaha warehouses', 'filters' => []], $this->h($s))->assertStatus(422);
        $this->postJson('/api/v1/me/saved-searches', ['name' => 'Bad', 'filters' => ['district' => 'LK-99']], $this->h($s))->assertStatus(422);
        $this->postJson('/api/v1/me/saved-searches', ['name' => 'Bad', 'filters' => ['published_after' => '2000-01-01']], $this->h($s))->assertStatus(422)
            ->assertJsonPath('error.code', 'property.search_empty');
        $id = $this->postJson('/api/v1/me/saved-searches', ['name' => 'Gampaha warehouses', 'filters' => ['district' => 'LK-12', 'purpose' => 'rent', 'sort' => 'price']], $this->h($s))
            ->assertCreated()->assertJsonPath('filters', ['district' => 'LK-12', 'purpose' => 'rent'])->assertJsonPath('alerts', true)->json('id');
        $this->patchJson("/api/v1/me/saved-searches/{$id}", ['alerts' => false], $this->h($o))->assertNotFound();
        $this->getJson('/api/v1/me/saved-searches', $this->h($o))->assertJsonCount(0, 'data');

        // Alert: only listings published after the search was saved; at most one a day.
        $this->artisan('ironworks:saved-search-alerts')->expectsOutputToContain('sent: 0')->assertSuccessful();
        $this->travel(2)->hours();
        $this->published($o, ['title' => 'New store in Kadawatha', 'town' => 'Kadawatha', 'exact_address' => 'Kandy road']);
        $this->published($o, ['title' => 'Lease only yard', 'for_rent' => false, 'town' => 'Wattala', 'exact_address' => 'Negombo road']);
        $this->artisan('ironworks:saved-search-alerts')->expectsOutputToContain('sent: 1')->assertSuccessful();
        $n = DB::table('notifications')->where('actor_id', $s->personalActor->id)->where('kind', 'saved_search_match')->sole();
        $this->assertSame(1, json_decode($n->data, true)['count']);
        $this->travel(2)->hours();
        $this->published($o, ['title' => 'Another store', 'town' => 'Ragama', 'exact_address' => 'Station road']);
        $this->artisan('ironworks:saved-search-alerts')->expectsOutputToContain('sent: 0')->assertSuccessful();   // too soon
        $this->travel(1)->days();
        $this->artisan('ironworks:saved-search-alerts')->expectsOutputToContain('sent: 1')->assertSuccessful();   // the one held back
        $this->patchJson("/api/v1/me/saved-searches/{$id}", ['alerts' => false, 'name' => 'Gampaha'], $this->h($s))->assertOk()->assertJsonPath('alerts', false);
        $this->publishConfig(['property.max_saved_searches' => 1]);
        $this->postJson('/api/v1/me/saved-searches', ['name' => 'Second', 'filters' => ['district' => 'LK-31']], $this->h($s))->assertStatus(409)
            ->assertJsonPath('error.code', 'property.too_many_searches');
        $this->deleteJson("/api/v1/me/saved-searches/{$id}", [], $this->h($s))->assertNoContent();
        $this->getJson('/api/v1/me/saved-searches', $this->h($s))->assertJsonCount(0, 'data');
    }
}
