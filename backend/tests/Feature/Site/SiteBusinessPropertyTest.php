<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Content\Services\LegalService;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Property\Models\PropertyInquiry;
use App\Domain\Property\Models\PropertyLease;
use App\Domain\Property\Models\PropertyLeaseOffer;
use App\Domain\Property\Models\PropertyListing;
use App\Domain\Property\Models\PropertyViewing;
use App\Domain\Property\Services\PropertyService;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-051f: My business → Warehouse rent / lease on the website — places, inquiries, viewings, lease offers and records. */
class SiteBusinessPropertyTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase, StaffTestHelpers;

    private const SITE = 'http://localhost';

    private User $owner;

    private User $seeker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        config(['ironworks.otp.test_code' => '246810']);
        $this->setModule('property', true, true);
        $this->setModule('lease', true, true);
        Category::query()->where('module', 'property')->update(['enabled' => true]);
        $this->owner = $this->propertyOwner('+94700002601');
        $this->seeker = $this->person('+94700002602');
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function propertyOwner(string $phone): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'PROPERTY_PROVIDER'], $this->h($u, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'PROPERTY_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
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

    private function form(array $over = []): array
    {
        return $over + ['category' => 'J.02', 'for_rent' => '0', 'for_lease' => '1', 'title' => 'Warehouse lease in Biyagama',
            'description' => 'Bonded-area warehouse with loading bays and three-phase power.', 'district' => 'LK-12', 'town' => 'Biyagama', 'lister' => 'owner',
            'exact_address' => 'Lot 7, Zone Road, Biyagama', 'lat' => '6.9512', 'lng' => '79.9876', 'floor_area' => '20000', 'area_unit' => 'sqft',
            'land_area' => '', 'land_unit' => 'perches', 'three_phase' => '1', 'truck_access' => '1', 'exclusive_viewings' => '1', 'loading_docks' => '3',
            'available_from' => '2027-04-01', 'price_period' => 'month', 'rent' => '800000', 'deposit' => '2400000', 'taxes_note' => 'VAT extra', 'renewal_terms' => '5% a year'];
    }

    private function publish(string $id): void
    {
        app(PropertyService::class)->moderate(app(StaffAccountService::class)->create('mod'.mt_rand().'@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]), $id, 'approve', null);
    }

    private function publishTerms(): int
    {
        $svc = app(StaffAccountService::class);
        $editor = $svc->create('ed'.mt_rand().'@example.test', 'Editor', self::phrase(), [StaffRole::ContentEditor]);
        $pub = $svc->create('pub'.mt_rand().'@example.test', 'Pub', self::phrase(), [StaffRole::Publisher]);
        $d = app(LegalService::class)->saveDraft($editor, 'lease_terms', ['title' => ['en' => 'Lease terms', 'si' => '', 'ta' => ''],
            'body' => ['en' => 'Lease terms v1', 'si' => '', 'ta' => ''], 'requires_acceptance' => true, 'change_note' => null]);

        return app(LegalService::class)->publish($pub, $d->id)->version;
    }

    public function test_place_inquiry_viewing_lease_offer_and_record(): void
    {
        $this->signIn('+94700002601');
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-business/places?lang={$l}")->assertOk()->assertSee(__('site.prw_none', [], $l));
        }
        $this->get(self::SITE.'/my-business/places/new?lang=en')->assertOk()->assertSee('value="J.02"', false);
        $this->post(self::SITE.'/my-business/places', $this->form(['for_lease' => '0']))->assertSessionHasErrors('form'); // rent or lease needed
        $this->post(self::SITE.'/my-business/places', $this->form())->assertRedirect();
        $l = PropertyListing::query()->sole();
        $this->assertSame(['draft', 'Lot 7, Zone Road, Biyagama', 'VAT extra', true], [$l->status, $l->exact_address, $l->taxes_note, (bool) $l->exclusive_viewings]);
        $this->assertNotNull($l->exact_point);
        $this->post(self::SITE."/my-business/places/{$l->id}/submit")->assertRedirect();
        $this->assertSame('submitted', $l->fresh()->status);
        $this->publish($l->id);
        // Editing from the website keeps every field (the save replaces the whole listing).
        $this->get(self::SITE."/my-business/places/{$l->id}?lang=en")->assertOk()->assertSee('6.9512')->assertSee('5% a year');
        $this->post(self::SITE."/my-business/places/{$l->id}/occupancy", ['occupancy' => 'under_negotiation'])->assertRedirect();
        $this->assertSame('under_negotiation', $l->fresh()->occupancy);

        $iid = $this->postJson("/api/v1/properties/{$l->id}/inquiries", ['purpose' => 'lease', 'intended_use' => 'Storage of steel', 'message' => 'Can I see it next week?'],
            $this->h($this->seeker, true))->assertCreated()->json('id');
        $this->flushHeaders();
        $page = $this->get(self::SITE."/my-business/inquiries/{$iid}?lang=en")->assertOk()->assertSee('Storage of steel')->assertSee('Can I see it next week?');
        $this->assertStringNotContainsString('+94700002602', $page->getContent());
        $this->post(self::SITE."/my-business/inquiries/{$iid}/answer", ['text' => ''])->assertSessionHasErrors('form'); // text required
        $this->post(self::SITE."/my-business/inquiries/{$iid}/answer", ['text' => 'Yes, any weekday morning.'])->assertRedirect();
        $this->assertSame('answered', PropertyInquiry::query()->find($iid)->status);
        $this->post(self::SITE."/my-business/inquiries/{$iid}/viewings", ['starts_at' => '2027-03-04T10:00', 'minutes' => '60'])->assertRedirect();
        $v = PropertyViewing::query()->sole();
        $this->assertSame(['proposed', 'owner', '2027-03-04 04:30'], [$v->status, $v->proposed_by, $v->starts_at->utc()->format('Y-m-d H:i')]);
        $this->postJson("/api/v1/property-viewings/{$v->id}/confirm", [], $this->h($this->seeker))->assertOk();
        $this->flushHeaders();
        $this->post(self::SITE."/my-business/inquiries/{$iid}/share_address")->assertRedirect();
        $this->assertNotNull(PropertyInquiry::query()->find($iid)->address_shared_at);

        $this->post(self::SITE."/my-business/inquiries/{$iid}/lease-offers", ['unit' => 'Whole warehouse', 'start_date' => '2027-04-01', 'end_date' => '2029-03-31',
            'rent' => '800000', 'rent_period' => 'month', 'payment_schedule' => 'Monthly in advance by the 5th', 'deposit' => '2400000', 'notice_days' => '90',
            'valid_until' => '2027-03-20'])->assertRedirect()->assertSessionHas('status', __('site.prw_offer_sent', [], 'en'));
        $this->post(self::SITE."/my-business/inquiries/{$iid}/lease-offers", ['unit' => 'Whole warehouse', 'start_date' => '2027-04-01', 'end_date' => '2029-03-31',
            'rent' => '780000', 'rent_period' => 'month', 'payment_schedule' => 'Monthly in advance by the 5th', 'valid_until' => '2027-03-20'])->assertRedirect();
        $o2 = PropertyLeaseOffer::query()->where('version', 2)->sole();
        $this->get(self::SITE."/my-business/inquiries/{$iid}?lang=en")->assertSee('780,000.00')->assertSee(__('site.ls_ostatus_superseded', [], 'en'));

        $tv = $this->publishTerms();
        $this->postJson("/api/v1/lease-offers/{$o2->id}/accept", ['version' => 2, 'terms_version' => $tv, 'acknowledge' => true], $this->h($this->seeker, true))->assertCreated();
        $this->flushHeaders();
        $lease = PropertyLease::query()->sole();
        $this->get(self::SITE.'/my-business/leases?lang=si')->assertOk()->assertSee($lease->number);
        $this->post(self::SITE."/my-business/leases/{$lease->id}/decline", ['reason' => ''])->assertSessionHasErrors('form');
        $this->post(self::SITE."/my-business/leases/{$lease->id}/confirm")->assertRedirect();
        $this->assertSame('confirmed', $lease->fresh()->status);
        $this->post(self::SITE."/my-business/leases/{$lease->id}/records", ['kind' => 'handover', 'body' => 'Keys handed over, meters read', 'event_date' => '2027-04-01'])->assertRedirect();
        $this->get(self::SITE."/my-business/leases/{$lease->id}?lang=en")->assertOk()->assertSee('Keys handed over, meters read');
        $this->post(self::SITE."/my-business/inquiries/{$iid}/message", ['body' => 'See you on the 1st'])->assertRedirect();
        $this->get(self::SITE."/my-business/inquiries/{$iid}?lang=ta")->assertSee('See you on the 1st')->assertSee('id="go-lease"', false);
    }

    public function test_other_owners_and_roles_cannot_reach_places_inquiries_or_leases(): void
    {
        $id = $this->postJson('/api/v1/me/property-listings', ['category' => 'J.02', 'for_rent' => true, 'for_lease' => false, 'title' => 'Workshop in Kelaniya',
            'description' => 'Workshop with three-phase power and an overhead crane.', 'district' => 'LK-12', 'town' => 'Kelaniya', 'floor_area' => '4000',
            'available_from' => '2027-04-01', 'price_period' => 'month', 'rent' => '150000'], $this->h($this->owner))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/property-listings/{$id}/submit", [], $this->h($this->owner))->assertOk();
        $this->flushHeaders();
        $this->publish($id);
        $iid = $this->postJson("/api/v1/properties/{$id}/inquiries", ['purpose' => 'rent', 'intended_use' => 'Fabrication'], $this->h($this->seeker, true))->assertCreated()->json('id');
        $this->flushHeaders();

        $this->propertyOwner('+94700002603');
        $this->signIn('+94700002603');
        $this->get(self::SITE."/my-business/places/{$id}")->assertNotFound();
        $this->post(self::SITE."/my-business/places/{$id}", $this->form(['title' => 'Taken over listing']))->assertNotFound();
        $this->post(self::SITE."/my-business/places/{$id}/withdraw")->assertNotFound();
        $this->post(self::SITE."/my-business/places/{$id}/occupancy", ['occupancy' => 'leased'])->assertNotFound();
        $this->get(self::SITE."/my-business/inquiries/{$iid}")->assertNotFound();
        $this->post(self::SITE."/my-business/inquiries/{$iid}/share_address")->assertNotFound();
        $this->post(self::SITE."/my-business/inquiries/{$iid}/message", ['body' => 'hi'])->assertNotFound();
        $this->post(self::SITE."/my-business/inquiries/{$iid}/lease-offers", ['unit' => 'All', 'start_date' => '2027-04-01', 'end_date' => '2028-03-31', 'rent' => '1',
            'rent_period' => 'month', 'payment_schedule' => 'Monthly', 'valid_until' => '2027-03-20'])->assertNotFound();
        $this->assertSame(['Workshop in Kelaniya', 'published', 'available', null], [PropertyListing::query()->find($id)->title, PropertyListing::query()->find($id)->status,
            PropertyListing::query()->find($id)->occupancy, PropertyInquiry::query()->find($iid)->address_shared_at]);
        $this->assertSame(0, PropertyLeaseOffer::query()->count());
        $this->post(self::SITE.'/sign-out');

        $e = $this->person('+94700002604');
        $this->postJson("/api/v1/actors/{$e->personalActor->id}/roles", ['role' => 'EMPLOYER'], $this->h($e, true))->assertSuccessful();
        $this->flushHeaders();
        $this->signIn('+94700002604');
        $this->get(self::SITE.'/my-business/places')->assertNotFound();
        $this->get(self::SITE.'/my-business/inquiries')->assertNotFound();
        $this->get(self::SITE.'/my-business/leases')->assertNotFound();
    }

    public function test_module_switches_stop_new_places_and_lease_offers(): void
    {
        $this->signIn('+94700002601');
        $this->setModule('property', true, false);
        $this->get(self::SITE.'/my-business/places/new')->assertNotFound();
        $this->post(self::SITE.'/my-business/places', $this->form())->assertNotFound();
        $this->get(self::SITE.'/my-business/places')->assertOk();
        $this->get(self::SITE.'/my-business/inquiries')->assertOk();
        $this->assertSame(0, PropertyListing::query()->count());
    }
}
