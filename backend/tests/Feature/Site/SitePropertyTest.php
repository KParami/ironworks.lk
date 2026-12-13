<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Content\Services\LegalService;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Property\Models\PropertyInquiry;
use App\Domain\Property\Models\PropertyLease;
use App\Domain\Property\Models\PropertyViewing;
use App\Domain\Property\Models\SavedSearch;
use App\Domain\Property\Services\PropertyService;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-081w: public property pages (approximate location only) and the seeker's inquiry/viewing pages. */
class SitePropertyTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase, StaffTestHelpers;

    private const SITE = 'http://localhost';

    private User $owner;

    private string $listing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        config(['ironworks.otp.test_code' => '246810']);
        Category::query()->where('module', 'property')->update(['enabled' => true]);
        $this->setModule('property', true, true);
        $o = $this->person('+94700000981');
        $this->postJson("/api/v1/actors/{$o->personalActor->id}/roles", ['role' => 'PROPERTY_PROVIDER'], $this->oh(true, $o))->assertSuccessful();
        ActorRole::query()->where('actor_id', $o->personalActor->id)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->listing = $this->postJson('/api/v1/me/property-listings', [
            'category' => 'J.01', 'for_rent' => true, 'for_lease' => true, 'title' => 'Warehouse near Ja-Ela junction',
            'description' => 'Clear-span warehouse with two loading bays and a wide road.', 'district' => 'LK-12', 'town' => 'Ja-Ela',
            'lat' => 7.093411, 'lng' => 79.993256, 'exact_address' => 'No. 12, Industrial Road, Ja-Ela', 'floor_area' => '12000',
            'available_from' => '2027-03-15', 'price_period' => 'month', 'rent' => '450000', 'deposit' => '900000',
        ], $this->oh(false, $o))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/property-listings/{$this->listing}/submit", [], $this->oh(false, $o))->assertOk();
        app(PropertyService::class)->moderate(app(StaffAccountService::class)->create('mod@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]), $this->listing, 'approve', null);
        $this->owner = $o;
        $this->flushHeaders();
    }

    private function oh(bool $idem = false, ?User $u = null): array
    {
        $u ??= $this->owner;

        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
    }

    public function test_public_pages_show_approximate_location_only_in_three_languages(): void
    {
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/properties?lang={$l}")->assertOk()->assertSee('Warehouse near Ja-Ela junction')->assertSee(__('site.pr_nav', [], $l));
            $page = $this->get(self::SITE."/properties/{$this->listing}?lang={$l}")->assertOk()->assertSee('450,000.00')
                ->assertSee(__('site.pr_ask_owner', [], $l))->assertSee(__('site.pr_sign_in_to_ask', [], $l))->getContent();
            $this->assertStringNotContainsString('Industrial Road', $page);
            $this->assertStringNotContainsString('7.0934', $page);
        }
        $this->get(self::SITE.'/properties?district=LK-11')->assertOk()->assertDontSee('Warehouse near Ja-Ela junction');
        $this->get(self::SITE.'/properties?purpose=lease&three_phase=1')->assertOk()->assertDontSee('Warehouse near Ja-Ela junction');

        $this->setModule('property', false, false);
        $this->get(self::SITE.'/?lang=en')->assertDontSee(route('site.property.index'), false);
        $this->get(self::SITE.'/properties')->assertNotFound();
        $this->get(self::SITE."/properties/{$this->listing}")->assertNotFound();
    }

    public function test_seeker_inquires_confirms_viewing_and_then_sees_the_address(): void
    {
        $this->post(self::SITE."/properties/{$this->listing}/inquire", ['purpose' => 'rent', 'intended_use' => 'Storage'])->assertRedirect();
        $this->assertSame(0, PropertyInquiry::query()->count());

        $this->signIn('+94700000982');
        $this->post(self::SITE."/properties/{$this->listing}/inquire", ['purpose' => 'rent', 'intended_use' => '<b>x</b>'])->assertSessionHasErrors('intended_use');
        $this->post(self::SITE."/properties/{$this->listing}/inquire", ['purpose' => 'lease', 'intended_use' => 'Storage of steel', 'duration_months' => 24])->assertRedirect();
        $i = PropertyInquiry::query()->sole();
        $this->post(self::SITE."/properties/{$this->listing}/inquire", ['purpose' => 'lease', 'intended_use' => 'Storage again'])->assertSessionHasErrors('form');
        $page = $this->get(self::SITE."/my-property-inquiries/{$i->id}?lang=en")->assertOk()->assertSee(__('site.pr_address_hidden', [], 'en'))->getContent();
        $this->assertStringNotContainsString('Industrial Road', $page);
        $this->get(self::SITE.'/my-property-inquiries')->assertOk()->assertSee($i->number);

        // Seeker proposes 5 March 10:00 Colombo time; owner confirms in the app.
        $this->post(self::SITE."/my-property-inquiries/{$i->id}/viewing", ['starts_at' => '2027-03-05T10:00', 'minutes' => 60])->assertRedirect();
        $v = PropertyViewing::query()->sole();
        $this->assertSame('2027-03-05 04:30', $v->starts_at->utc()->format('Y-m-d H:i'));
        $this->post(self::SITE."/property-viewings/{$v->id}/confirm")->assertSessionHasErrors('form');   // cannot confirm own proposal
        $this->postJson("/api/v1/property-viewings/{$v->id}/confirm", [], $this->oh())->assertOk();
        $this->get(self::SITE."/my-property-inquiries/{$i->id}")->assertOk()->assertSee('No. 12, Industrial Road, Ja-Ela');

        $this->post(self::SITE."/my-property-inquiries/{$i->id}/message", ['body' => 'Is there a night guard?'])->assertRedirect();
        $this->getJson("/api/v1/property-inquiries/{$i->id}/messages", $this->oh())->assertJsonPath('data.0.body', 'Is there a night guard?');
        $this->post(self::SITE."/property-viewings/{$v->id}/cancel", ['reason' => ''])->assertSessionHasErrors();
        $this->post(self::SITE."/property-viewings/{$v->id}/cancel", ['reason' => 'Plans changed'])->assertRedirect();
        $this->assertSame('cancelled', $v->fresh()->status);
        $this->post(self::SITE."/my-property-inquiries/{$i->id}/close")->assertRedirect();
        $this->assertSame('closed', $i->fresh()->status);
    }

    public function test_other_people_cannot_see_or_act_on_an_inquiry(): void
    {
        $this->signIn('+94700000983');
        $this->post(self::SITE."/properties/{$this->listing}/inquire", ['purpose' => 'rent', 'intended_use' => 'Workshop'])->assertRedirect();
        $i = PropertyInquiry::query()->sole();
        $v = $this->postJson("/api/v1/property-inquiries/{$i->id}/viewings", ['starts_at' => '2027-03-05T10:00:00+05:30'], $this->oh())->assertCreated()->json('id');

        $this->post(self::SITE.'/sign-out');
        $this->signIn('+94700000984');
        $this->get(self::SITE."/my-property-inquiries/{$i->id}")->assertNotFound();
        $this->post(self::SITE."/my-property-inquiries/{$i->id}/message", ['body' => 'Hello'])->assertNotFound();
        $this->post(self::SITE."/my-property-inquiries/{$i->id}/close")->assertNotFound();
        $this->post(self::SITE."/property-viewings/{$v}/confirm")->assertNotFound();
        $this->assertSame('proposed', PropertyViewing::query()->find($v)->status);
        $this->get(self::SITE.'/my-property-inquiries')->assertOk()->assertDontSee($i->number);
    }

    public function test_seeker_accepts_a_lease_offer_on_the_web_after_acknowledging_terms(): void
    {
        $this->setModule('lease', true, true);
        $this->signIn('+94700000985');
        $this->post(self::SITE."/properties/{$this->listing}/inquire", ['purpose' => 'lease', 'intended_use' => 'Storage of steel'])->assertRedirect();
        $i = PropertyInquiry::query()->sole();
        $offer = fn (string $rent) => $this->postJson("/api/v1/property-inquiries/{$i->id}/lease-offers", ['unit' => 'Whole warehouse', 'start_date' => '2027-04-01',
            'end_date' => '2028-03-31', 'rent' => $rent, 'rent_period' => 'month', 'payment_schedule' => 'Monthly in advance', 'valid_until' => '2027-03-20'], $this->oh())->assertCreated()->json();
        $offer('450000');
        $v2 = $offer('440000');

        // No published lease terms: the page says so and offers no acceptance form.
        $this->get(self::SITE."/my-property-inquiries/{$i->id}?lang=en")->assertOk()->assertSee(__('site.ls_version', ['v' => 2], 'en'))
            ->assertSee(__('errors.lease.terms_missing', [], 'en'))->assertDontSee('name="acknowledge"', false);

        $svc = app(StaffAccountService::class);
        $d = app(LegalService::class)->saveDraft($svc->create('ed@example.test', 'Ed', self::phrase(), [StaffRole::ContentEditor]), 'lease_terms',
            ['title' => ['en' => 'Lease terms'], 'body' => ['en' => 'This record is not a lease agreement.'], 'requires_acceptance' => false, 'change_note' => null]);
        $tv = app(LegalService::class)->publish($svc->create('pub@example.test', 'Pub', self::phrase(), [StaffRole::Publisher]), $d->id)->version;
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-property-inquiries/{$i->id}?lang={$l}")->assertOk()->assertSee('This record is not a lease agreement.')
                ->assertSee(__('site.ls_accept', [], $l))->assertSee(__('site.ls_earlier', ['n' => 1], $l));
        }
        $this->post(self::SITE."/lease-offers/{$v2['id']}/accept", ['version' => 2, 'terms_version' => $tv])->assertSessionHasErrors('acknowledge');
        $this->post(self::SITE."/lease-offers/{$v2['id']}/accept", ['version' => 1, 'terms_version' => $tv, 'acknowledge' => '1'])->assertSessionHasErrors('form');
        $this->post(self::SITE."/lease-offers/{$v2['id']}/accept", ['version' => 2, 'terms_version' => $tv, 'acknowledge' => '1'])->assertRedirect();
        $lease = PropertyLease::query()->sole();
        $this->assertSame([2, $tv], [$lease->offer->version, $lease->terms_version]);
        $this->get(self::SITE.'/my-leases')->assertOk()->assertSee($lease->number);
        $this->get(self::SITE."/my-leases/{$lease->id}?lang=en")->assertOk()->assertSee('440,000.00')->assertSee(__('site.ls_status_accepted', [], 'en'));
        $this->post(self::SITE."/my-leases/{$lease->id}/record", ['kind' => 'note', 'body' => 'Looking forward to it'])->assertRedirect();
        $this->post(self::SITE."/my-leases/{$lease->id}/record", ['kind' => 'return', 'body' => 'x'])->assertSessionHasErrors('kind');
        $this->post(self::SITE."/my-leases/{$lease->id}/cancel", ['reason' => 'Found another place'])->assertRedirect();
        $this->assertSame('cancelled', $lease->fresh()->status);

        // Another person sees nothing.
        $this->post(self::SITE.'/sign-out');
        $this->signIn('+94700000986');
        $this->get(self::SITE."/my-leases/{$lease->id}")->assertNotFound();
        $this->post(self::SITE."/my-leases/{$lease->id}/record", ['kind' => 'note', 'body' => 'Hello'])->assertNotFound();
        $this->post(self::SITE."/lease-offers/{$v2['id']}/decline")->assertNotFound();

        $this->setModule('lease', false, false);
        $this->post(self::SITE."/lease-offers/{$v2['id']}/decline")->assertNotFound();
    }

    public function test_compare_and_saved_searches_on_the_web(): void
    {
        $o = $this->owner;
        $second = $this->postJson('/api/v1/me/property-listings', [
            'category' => 'J.01', 'for_rent' => true, 'for_lease' => false, 'title' => 'Workshop in Kadawatha', 'description' => 'Workshop with three-phase power and a yard.',
            'district' => 'LK-12', 'town' => 'Kadawatha', 'lat' => 7.0, 'lng' => 79.95, 'exact_address' => 'Kandy road', 'floor_area' => '5000',
            'available_from' => '2027-03-15', 'price_period' => 'month', 'rent' => '200000',
        ], $this->oh(false, $o))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/property-listings/{$second}/submit", [], $this->oh(false, $o))->assertOk();
        app(PropertyService::class)->moderate(app(StaffAccountService::class)->create('mod2@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]), $second, 'approve', null);
        $this->flushHeaders();

        foreach (['en', 'si', 'ta'] as $l) {
            $page = $this->get(self::SITE."/properties/compare?lang={$l}&ids[]={$this->listing}&ids[]={$second}")->assertOk()
                ->assertSee('Warehouse near Ja-Ela junction')->assertSee('Workshop in Kadawatha')->assertSee('200,000.00')->assertSee(__('site.pr_compare', [], $l))->getContent();
            $this->assertStringNotContainsString('Industrial Road', $page);
        }
        $this->get(self::SITE."/properties/compare?ids[]={$second}")->assertRedirect(route('site.property.index'))->assertSessionHasErrors('compare');
        $this->get(self::SITE.'/properties?district=LK-12&lang=en')->assertOk()->assertDontSee(__('site.pr_save_search_btn', [], 'en'));   // signed out

        $this->signIn('+94700000989');
        $this->get(self::SITE.'/properties?district=LK-12&three_phase=1&lang=en')->assertOk()->assertSee(__('site.pr_save_search_btn', [], 'en'));
        $this->get(self::SITE.'/properties?lang=en')->assertOk()->assertDontSee(__('site.pr_save_search_btn', [], 'en'));   // nothing to save
        $this->post(self::SITE.'/my-saved-searches', ['name' => 'Gampaha', 'filters' => ['district' => 'LK-12', 'three_phase' => '1'], 'alerts' => '1'])
            ->assertRedirect(route('site.property.saved'));
        $s = SavedSearch::query()->sole();
        $this->assertSame(['district' => 'LK-12', 'three_phase' => '1'], $s->filters);
        $this->get(self::SITE.'/my-saved-searches?lang=en')->assertOk()->assertSee('Gampaha')->assertSee(__('site.pr_alerts_on', [], 'en'));
        $this->post(self::SITE."/my-saved-searches/{$s->id}/alerts-off")->assertRedirect();
        $this->assertFalse($s->fresh()->alerts);
        $this->post(self::SITE."/my-saved-searches/{$s->id}/delete")->assertRedirect();
        $this->assertSame(0, SavedSearch::query()->count());

        // Someone else's saved search cannot be changed from this account.
        $other = $this->person('+94700000990');
        $theirs = $this->postJson('/api/v1/me/saved-searches', ['name' => 'Theirs', 'filters' => ['district' => 'LK-31']], $this->oh(false, $other))->assertCreated()->json('id');
        $this->flushHeaders();
        $this->post(self::SITE."/my-saved-searches/{$theirs}/delete")->assertNotFound();
        $this->assertSame(1, SavedSearch::query()->count());
    }
}
