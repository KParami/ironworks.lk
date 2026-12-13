<?php

namespace Tests\Feature\Property;

use App\Domain\Catalog\Models\Category;
use App\Domain\Content\Services\LegalService;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Property\Models\PropertyLease;
use App\Domain\Property\Models\PropertyLeaseOffer;
use App\Domain\Property\Services\LeaseService;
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

/** IW-090 acceptance (WH-06/08): versioned offers, acknowledgement of published terms, one winner, records. */
class LeaseTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase, StaffTestHelpers;

    private User $owner;

    private string $listing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        $this->setModule('property', true, true);
        $this->setModule('lease', true, true);
        Category::query()->where('module', 'property')->update(['enabled' => true]);
        $o = $this->person('+94700000991');
        $this->postJson("/api/v1/actors/{$o->personalActor->id}/roles", ['role' => 'PROPERTY_PROVIDER'], $this->h($o, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $o->personalActor->id)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->listing = $this->postJson('/api/v1/me/property-listings', [
            'category' => 'J.02', 'for_rent' => false, 'for_lease' => true, 'title' => 'Warehouse lease in Biyagama',
            'description' => 'Bonded-area warehouse with loading bays and three-phase power.', 'district' => 'LK-12', 'town' => 'Biyagama',
            'exact_address' => 'Lot 7, Zone Road, Biyagama', 'floor_area' => '20000', 'available_from' => '2027-04-01', 'price_period' => 'month', 'rent' => '800000',
        ], $this->h($o))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/property-listings/{$this->listing}/submit", [], $this->h($o))->assertOk();
        app(PropertyService::class)->moderate(app(StaffAccountService::class)->create('mod@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]), $this->listing, 'approve', null);
        $this->owner = $o;
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function publishTerms(string $text = 'Lease terms v1'): int
    {
        $svc = app(StaffAccountService::class);
        $editor = $svc->create('ed'.mt_rand().'@example.test', 'Editor', self::phrase(), [StaffRole::ContentEditor]);
        $pub = $svc->create('pub'.mt_rand().'@example.test', 'Pub', self::phrase(), [StaffRole::Publisher]);
        $d = app(LegalService::class)->saveDraft($editor, 'lease_terms', ['title' => ['en' => 'Lease terms', 'si' => '', 'ta' => ''],
            'body' => ['en' => $text, 'si' => '', 'ta' => ''], 'requires_acceptance' => true, 'change_note' => null]);

        return app(LegalService::class)->publish($pub, $d->id)->version;
    }

    private function inquiry(User $seeker): string
    {
        return $this->postJson("/api/v1/properties/{$this->listing}/inquiries", ['purpose' => 'lease', 'intended_use' => 'Storage of steel'], $this->h($seeker, true))
            ->assertCreated()->json('id');
    }

    private function offer(string $inquiry, array $over = [], int $status = 201): ?array
    {
        $res = $this->postJson("/api/v1/property-inquiries/{$inquiry}/lease-offers", $over + [
            'unit' => 'Whole warehouse, bays 1–3', 'start_date' => '2027-04-01', 'end_date' => '2029-03-31', 'rent' => '800000', 'rent_period' => 'month',
            'payment_schedule' => 'Monthly in advance by the 5th', 'deposit' => '2400000', 'notice_days' => 90, 'valid_until' => '2027-03-20',
        ], $this->h($this->owner))->assertStatus($status);

        return $status === 201 ? $res->json() : null;
    }

    public function test_versions_terms_acknowledgement_and_confirmation(): void
    {
        $s = $this->person('+94700000992');
        $x = $this->person('+94700000993');
        $i = $this->inquiry($s);

        // Only the owner offers; dates are checked.
        $this->postJson("/api/v1/property-inquiries/{$i}/lease-offers", ['unit' => 'x'], $this->h($s))->assertStatus(422);
        $this->offer($i, ['start_date' => '2027-02-01'], 422);
        $this->offer($i, ['valid_until' => '2027-05-01'], 422);
        $v1 = $this->offer($i);
        $this->assertSame(1, $v1['version']);
        $this->assertDatabaseHas('notifications', ['actor_id' => $s->personalActor->id, 'kind' => 'lease_update']);
        $this->getJson("/api/v1/property-inquiries/{$i}/lease-offers", $this->h($x))->assertNotFound();

        // A change is a new version; the old one is kept unchanged and can no longer be accepted.
        $v2 = $this->offer($i, ['rent' => '780000']);
        $this->assertSame(2, $v2['version']);
        $this->getJson("/api/v1/property-inquiries/{$i}/lease-offers", $this->h($s))->assertJsonPath('data.0.rent', '780000.00')
            ->assertJsonPath('data.1.status', 'superseded')->assertJsonPath('data.1.rent', '800000.00');
        try {
            DB::transaction(fn () => DB::table('property_lease_offers')->where('id', $v1['id'])->update(['rent' => '1']));
            $this->fail('offer terms must be frozen');
        } catch (QueryException $e) {
            $this->assertStringContainsString('cannot be changed', $e->getMessage());
        }

        // No published lease terms yet: acceptance is refused.
        $this->postJson("/api/v1/lease-offers/{$v2['id']}/accept", ['version' => 2, 'terms_version' => 1, 'acknowledge' => true], $this->h($s, true))
            ->assertStatus(409)->assertJsonPath('error.code', 'lease.terms_missing');
        $tv = $this->publishTerms();
        // Lease terms never become a sitewide "please accept" prompt.
        $this->getJson('/api/v1/me/policies/pending', $this->as($s))->assertJsonMissing(['kind' => 'lease_terms']);
        $this->getJson('/api/v1/lease-terms', $this->as($s))->assertJsonPath('published', true)->assertJsonPath('version', $tv);

        $this->postJson("/api/v1/lease-offers/{$v1['id']}/accept", ['version' => 1, 'terms_version' => $tv, 'acknowledge' => true], $this->h($s, true))->assertStatus(409);
        $this->postJson("/api/v1/lease-offers/{$v2['id']}/accept", ['version' => 1, 'terms_version' => $tv, 'acknowledge' => true], $this->h($s, true))
            ->assertStatus(409)->assertJsonPath('error.code', 'lease.version_changed');
        $this->postJson("/api/v1/lease-offers/{$v2['id']}/accept", ['version' => 2, 'terms_version' => $tv], $this->h($s, true))->assertStatus(422);
        $this->postJson("/api/v1/lease-offers/{$v2['id']}/accept", ['version' => 2, 'terms_version' => $tv, 'acknowledge' => true], $this->h($this->owner, true))->assertForbidden();
        $this->postJson("/api/v1/lease-offers/{$v2['id']}/accept", ['version' => 2, 'terms_version' => $tv, 'acknowledge' => true], $this->h($x, true))->assertNotFound();
        $lease = $this->postJson("/api/v1/lease-offers/{$v2['id']}/accept", ['version' => 2, 'terms_version' => $tv, 'acknowledge' => true, 'locale' => 'si'], $this->h($s, true))
            ->assertCreated()->assertJsonPath('status', 'accepted')->assertJsonPath('terms_version', $tv)->assertJsonPath('offer.version', 2)->json('id');
        $this->assertDatabaseHas('property_listings', ['id' => $this->listing, 'occupancy' => 'held']);
        $this->offer($i, [], 409);   // no new version once accepted

        // Owner confirms; the seeker now sees the exact address on the lease record.
        $this->postJson("/api/v1/leases/{$lease}/confirm", [], $this->h($s))->assertStatus(409);
        $this->getJson("/api/v1/leases/{$lease}", $this->h($x))->assertNotFound();
        $this->postJson("/api/v1/leases/{$lease}/confirm", [], $this->h($this->owner))->assertOk()->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('exact_address', 'Lot 7, Zone Road, Biyagama');
        $this->assertDatabaseHas('property_listings', ['id' => $this->listing, 'occupancy' => 'leased']);

        // Records are append-only; return ends an active lease; payment entries are declarations only.
        $this->postJson("/api/v1/leases/{$lease}/records", ['kind' => 'handover', 'body' => 'Keys 1–4 handed over; meter 10234 kWh', 'event_date' => '2027-03-30'], $this->h($this->owner))->assertCreated();
        $this->postJson("/api/v1/leases/{$lease}/records", ['kind' => 'return', 'body' => 'Returned'], $this->h($this->owner))->assertStatus(409);   // not active yet
        $this->travelTo(Carbon::parse('2027-04-01 08:00', 'Asia/Colombo'));
        $this->assertSame(['activated' => 1, 'expired_offers' => 0], app(LeaseService::class)->tick());
        $this->postJson("/api/v1/leases/{$lease}/cancel", ['reason' => 'Changed mind'], $this->h($s))->assertStatus(409);
        $this->postJson("/api/v1/leases/{$lease}/records", ['kind' => 'payment_declared', 'body' => 'April rent paid by bank transfer', 'amount' => '780000'], $this->h($s))->assertCreated();
        $this->postJson("/api/v1/leases/{$lease}/records", ['kind' => 'return', 'body' => 'Returned'], $this->h($s))->assertStatus(409);   // owner records the return
        $res = $this->getJson("/api/v1/leases/{$lease}", $this->h($s))->assertOk();
        $this->assertSame(['status', 'status', 'handover', 'status', 'payment_declared'], array_column($res->json('events'), 'kind'));
        try {
            DB::transaction(fn () => DB::table('property_lease_events')->where('lease_id', $lease)->delete());
            $this->fail('records must be append-only');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
        $this->postJson("/api/v1/leases/{$lease}/records", ['kind' => 'return', 'body' => 'Premises returned, keys received'], $this->h($this->owner))->assertCreated();
        $this->assertSame('ended', PropertyLease::query()->find($lease)->status);
        $this->assertDatabaseHas('property_listings', ['id' => $this->listing, 'occupancy' => 'available']);

        // Staff see lease records read-only, without the parties' record text.
        $mod = app(StaffAccountService::class)->create('mod2@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]);
        $mod->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();
        $now = now()->getTimestamp();
        $this->withSession([Auth::guard('staff')->getName() => $mod->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now])
            ->get(self::ADMIN.'/property/leases?status=ended')->assertOk()->assertSee(PropertyLease::query()->find($lease)->number)->assertDontSee('April rent paid');
    }

    public function test_two_acceptances_for_overlapping_dates_have_one_winner(): void
    {
        $tv = $this->publishTerms();
        $a = $this->person('+94700000994');
        $b = $this->person('+94700000995');
        $oa = $this->offer($this->inquiry($a));
        $ob = $this->offer($this->inquiry($b), ['start_date' => '2028-01-01', 'end_date' => '2028-12-31']);

        $this->postJson("/api/v1/lease-offers/{$oa['id']}/accept", ['version' => 1, 'terms_version' => $tv, 'acknowledge' => true], $this->h($a, true))->assertCreated();
        $this->postJson("/api/v1/lease-offers/{$ob['id']}/accept", ['version' => 1, 'terms_version' => $tv, 'acknowledge' => true], $this->h($b, true))
            ->assertStatus(409)->assertJsonPath('error.code', 'lease.overlap');
        $this->assertSame('sent', PropertyLeaseOffer::query()->find($ob['id'])->status);   // the failed acceptance left nothing behind
        $this->assertSame(1, PropertyLease::query()->count());

        // The database itself refuses a second hold.
        try {
            DB::transaction(fn () => DB::table('property_leases')->insert(['id' => (string) Str::uuid(), 'number' => 'LSE-X', 'offer_id' => $ob['id'],
                'listing_id' => $this->listing, 'owner_actor_id' => $this->owner->personalActor->id, 'seeker_actor_id' => $b->personalActor->id,
                'start_date' => '2028-06-01', 'end_date' => '2028-07-01', 'status' => 'accepted', 'terms_document_id' => DB::table('legal_documents')->value('id'),
                'terms_version' => $tv, 'terms_locale' => 'en', 'acknowledged_at' => now(), 'created_at' => now(), 'updated_at' => now()]));
            $this->fail('overlap must be refused');
        } catch (QueryException $e) {
            $this->assertSame('23P01', $e->errorInfo[0]);
        }

        // Declining the first releases the dates; the second seeker can then accept.
        $first = PropertyLease::query()->sole();
        $this->postJson("/api/v1/leases/{$first->id}/decline", [], $this->h($this->owner))->assertStatus(422);
        $this->postJson("/api/v1/leases/{$first->id}/decline", ['reason' => 'Prefer a longer term'], $this->h($this->owner))->assertOk()->assertJsonPath('status', 'declined');
        $this->postJson("/api/v1/lease-offers/{$ob['id']}/accept", ['version' => 1, 'terms_version' => $tv, 'acknowledge' => true], $this->h($b, true))->assertCreated();

        // Seeker declines / owner withdraws; module switch.
        $c = $this->person('+94700000996');
        $oc = $this->offer($this->inquiry($c), ['start_date' => '2030-01-01', 'end_date' => '2030-12-31']);
        $this->postJson("/api/v1/lease-offers/{$oc['id']}/withdraw", [], $this->h($c))->assertForbidden();
        $this->postJson("/api/v1/lease-offers/{$oc['id']}/decline", [], $this->h($c))->assertOk()->assertJsonPath('status', 'declined');
        $this->travelTo(Carbon::parse('2027-03-25 09:00', 'Asia/Colombo'));
        $this->setModule('lease', false, false);
        $this->postJson('/api/v1/property-inquiries/'.PropertyLeaseOffer::query()->find($oc['id'])->inquiry_id.'/lease-offers', [], $this->h($this->owner))->assertStatus(403);
    }
}
