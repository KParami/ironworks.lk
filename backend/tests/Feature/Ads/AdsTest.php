<?php

namespace Tests\Feature\Ads;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdPlacement;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Payment;
use App\Domain\Files\Models\StoredFile;
use App\Domain\Identity\Models\User;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-071 acceptance: adverts run only after content approval AND verified payment (or free with a second, finance person). */
class AdsTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase, StaffTestHelpers;

    private StaffUser $publisher;

    private StaffUser $prep;

    private StaffUser $appr;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('ironworks.files.disk'));
        Mail::fake();
        $this->publishConfig(['billing.invoicing_enabled' => true, 'billing.bank_account_number' => '0001112223', 'billing.bank_name' => 'Example Bank', 'company.legal_name' => 'Example Platform (Pvt) Ltd',
            'module.advertising' => ['customer' => true, 'provider' => true, 'min_app_version' => '0.0.0']]);
        $this->publisher = $this->member('pub@example.test', [StaffRole::Publisher]);
        $this->prep = $this->member('prep@example.test', [StaffRole::FinancePreparer]);
        $this->appr = $this->member('appr@example.test', [StaffRole::FinanceApprover]);
    }

    private function member(string $email, array $roles): StaffUser
    {
        $s = app(StaffAccountService::class)->create($email, ucfirst(strtok($email, '@')), self::phrase(), $roles);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

        return $s->fresh();
    }

    private function asStaff(StaffUser $s, bool $stepUp = true): static
    {
        $this->flushSession();
        $now = now()->getTimestamp();
        $session = [Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now];
        if ($stepUp) {
            $session['staff.step_up_at'] = $now;
        }

        return $this->withSession($session);
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function setPrice(string $code, string $price, int $slots = 3): AdPlacement
    {
        $p = AdPlacement::query()->where('code', $code)->firstOrFail();
        $this->asStaff($this->appr)->post(self::ADMIN."/ads/placements/{$p->id}", $this->placementForm($p, ['price_per_day' => $price, 'slots' => $slots]))
            ->assertSessionHas('status', __('admin.ads.placement_saved'));

        return $p->fresh();
    }

    private function placementForm(?AdPlacement $p, array $over = []): array
    {
        return $over + ['name' => $p?->name ?? ['en' => 'Category banner', 'si' => 'කාණ්ඩ බැනරය', 'ta' => 'வகை பதாகை'], 'surface' => $p?->surface ?? 'both',
            'image_width' => $p?->image_width ?? 1000, 'image_height' => $p?->image_height ?? 250, 'price_per_day' => $p?->price_per_day ?? '', 'slots' => $p?->slots ?? 2, 'active' => '1'];
    }

    private function image(User $u, string $state = StoredFile::CLEAN): StoredFile
    {
        $img = imagecreatetruecolor(600, 200);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        $f = new StoredFile(['owner_actor_id' => $u->personalActor->id, 'uploaded_by_user_id' => $u->id, 'purpose' => 'ad_creative', 'mime' => 'image/png', 'declared_size_bytes' => strlen($png), 'upload_expires_at' => now()]);
        $extra = $state === StoredFile::CLEAN ? ['storage_key' => 'clean/'.Str::random(8), 'sha256' => hash('sha256', $png), 'size_bytes' => strlen($png), 'scanned_at' => now()] : [];
        $f->forceFill(['state' => $state] + $extra)->save();
        if ($state === StoredFile::CLEAN) {
            Storage::disk((string) config('ironworks.files.disk'))->put($f->storage_key, $png);
        }

        return $f;
    }

    private function body(array $over = []): array
    {
        $today = now('Asia/Colombo')->toDateString();

        return $over + ['placement' => 'home_banner_app', 'title' => 'Steel gates promo', 'headline' => ['en' => 'Strong steel gates', 'si' => 'ශක්තිමත් වානේ ගේට්ටු', 'ta' => 'உறுதியான எஃகு வாயில்கள்'],
            'body' => ['en' => 'Made in Gampaha', 'si' => '', 'ta' => ''], 'link_url' => 'https://example.test/gates', 'districts' => [], 'start_on' => $today, 'end_on' => now('Asia/Colombo')->addDays(4)->toDateString()];
    }

    /** Draft → image → submitted. */
    private function submitted(User $u, array $over = []): string
    {
        $id = $this->postJson('/api/v1/ad-campaigns', $this->body($over), $this->h($u, true))->assertCreated()->json('id');
        $this->putJson("/api/v1/ad-campaigns/{$id}/creative", ['file_id' => $this->image($u)->id], $this->h($u))->assertOk()->assertJsonPath('has_creative', true);
        $this->postJson("/api/v1/ad-campaigns/{$id}/submit", [], $this->h($u, true))->assertOk()->assertJsonPath('status', 'submitted');

        return $id;
    }

    public function test_nothing_can_be_booked_until_finance_sets_a_price(): void
    {
        $u = $this->person('+94700000951');
        $this->getJson('/api/v1/ad-placements', $this->h($u))->assertOk()->assertJsonPath('data.0.for_sale', false);
        $this->postJson('/api/v1/ad-campaigns', $this->body(), $this->h($u, true))->assertStatus(422)->assertJsonPath('error.code', 'ads.placement_unavailable');
        // A publisher may not set prices; a finance approver must step up first.
        $p = AdPlacement::query()->where('code', 'home_banner_app')->firstOrFail();
        $this->asStaff($this->publisher)->post(self::ADMIN."/ads/placements/{$p->id}", $this->placementForm($p, ['price_per_day' => '1000']))->assertForbidden();
        $this->asStaff($this->appr, false)->post(self::ADMIN."/ads/placements/{$p->id}", $this->placementForm($p, ['price_per_day' => '1000']));
        $this->assertNull($p->fresh()->price_per_day);
        $this->setPrice('home_banner_app', '1000.50');
        $this->postJson('/api/v1/ad-campaigns', $this->body(), $this->h($u, true))->assertCreated()->assertJsonPath('price', '5002.50')->assertJsonPath('status', 'draft');
        $this->assertDatabaseHas('audit_events', ['action' => 'ad_placement.updated']);
    }

    public function test_paid_advert_runs_only_after_approval_and_verified_payment(): void
    {
        $this->setPrice('home_banner_app', '1000');
        $u = $this->person('+94700000952', 'Nimal');
        $id = $this->submitted($u);
        $this->getJson('/api/v1/ads?placement=home_banner_app')->assertOk()->assertJsonCount(0, 'data');

        // Publisher approves (step-up required) → invoice issued, still not live.
        $this->asStaff($this->publisher, false)->post(self::ADMIN."/ads/{$id}/decide", ['decision' => 'approve']);
        $this->assertSame('submitted', AdCampaign::query()->find($id)->status);
        $this->asStaff($this->publisher)->get(self::ADMIN.'/ads')->assertOk()->assertSee(AdCampaign::query()->find($id)->number);
        $this->asStaff($this->publisher)->get(self::ADMIN."/ads/{$id}/creative")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->asStaff($this->publisher)->post(self::ADMIN."/ads/{$id}/decide", ['decision' => 'approve'])->assertSessionHas('status', __('admin.ads.approved'));
        $c = AdCampaign::query()->find($id);
        $this->assertSame('awaiting_payment', $c->status);
        $inv = Invoice::query()->findOrFail($c->invoice_id);
        $this->assertSame(['advertising', 'ad_campaign', $c->id, '5000.00'], [$inv->purpose, $inv->source_type, $inv->source_id, $inv->total]);
        $this->getJson('/api/v1/ads?placement=home_banner_app')->assertJsonCount(0, 'data');
        $this->get("/api/v1/ads/{$id}/creative")->assertNotFound();
        $this->getJson("/api/v1/ad-campaigns/{$id}", $this->h($u))->assertJsonPath('status', 'awaiting_payment')->assertJsonPath('invoice_id', $inv->id);
        // Approved adverts cannot be edited or cancelled by the advertiser.
        $this->putJson("/api/v1/ad-campaigns/{$id}", $this->body(['title' => 'Changed']), $this->h($u))->assertStatus(409)->assertJsonPath('error.code', 'ads.not_editable');
        $this->postJson("/api/v1/ad-campaigns/{$id}/cancel", [], $this->h($u))->assertStatus(409);

        // Payment submitted and checked by finance → live.
        $pid = $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '5000.00', 'paid_on' => now()->toDateString(), 'reference' => 'BOC-AD-1'], $this->h($u, true))->assertCreated()->json('id');
        $this->assertSame('awaiting_payment', $c->fresh()->status); // submitted is not verified
        $this->asStaff($this->prep)->post(self::ADMIN."/billing/payments/{$pid}/decide", ['stage' => 'check', 'ok' => '1']);
        $this->assertSame('confirmed', Payment::query()->find($pid)->status);
        $this->assertSame('paid', $c->fresh()->status);

        $ad = $this->getJson('/api/v1/ads?placement=home_banner_app&locale=si')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sponsored', true)->assertJsonPath('data.0.headline', 'ශක්තිමත් වානේ ගේට්ටු')->assertJsonPath('data.0.body', 'Made in Gampaha')->json('data.0');
        $this->assertArrayNotHasKey('actor_id', $ad);
        $img = $this->get("/api/v1/ads/{$id}/creative")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $size = getimagesizefromstring((string) $img->getContent());
        $this->assertSame([1200, 400, IMAGETYPE_JPEG], [$size[0], $size[1], $size[2]]); // re-drawn at the placement size

        // One counted impression per viewer per day; clicks separate; unknown campaigns answer the same.
        $this->postJson("/api/v1/ads/{$id}/events", ['type' => 'impression'])->assertNoContent();
        $this->postJson("/api/v1/ads/{$id}/events", ['type' => 'impression'])->assertNoContent();
        $this->postJson("/api/v1/ads/{$id}/events", ['type' => 'click'])->assertNoContent();
        $this->postJson('/api/v1/ads/'.Str::uuid().'/events', ['type' => 'click'])->assertNoContent();
        $this->postJson("/api/v1/ads/{$id}/events", ['type' => 'hack'])->assertStatus(422);
        $this->getJson("/api/v1/ad-campaigns/{$id}", $this->h($u))->assertJsonPath('status', 'active')->assertJsonPath('stats.impressions', 1)->assertJsonPath('stats.clicks', 1);
        $this->assertSame(0, DB::table('ad_event_keys')->where('key', 'like', '%127.0.0.1%')->count()); // only hashes are stored
    }

    public function test_free_advert_needs_a_different_finance_person_and_the_database_enforces_it(): void
    {
        $this->setPrice('featured_provider', '500');
        $u = $this->person('+94700000953');
        $super = $this->member('super@example.test', [StaffRole::SuperAdmin]);
        $id = $this->submitted($u, ['placement' => 'featured_provider']);
        $this->asStaff($super)->post(self::ADMIN."/ads/{$id}/decide", ['decision' => 'approve_free'])->assertSessionHas('status', __('admin.ads.approved_free_waiting'));
        $c = AdCampaign::query()->find($id);
        $this->assertSame(['awaiting_payment', true, null], [$c->status, $c->free, $c->invoice_id]);
        // The reviewer cannot also approve it as free; a publisher has no finance permission.
        $this->asStaff($super)->post(self::ADMIN."/ads/{$id}/approve-free")->assertSessionHasErrors(['action' => __('errors.ads.same_person')]);
        $this->asStaff($this->publisher)->post(self::ADMIN."/ads/{$id}/approve-free")->assertForbidden();
        // Even a direct database change cannot make it live without the second person.
        try {
            DB::transaction(fn () => DB::table('ad_campaigns')->where('id', $id)->update(['status' => 'paid']));
            $this->fail('database allowed an unpaid advert to go live');
        } catch (QueryException $e) {
            $this->assertStringContainsString('ad_campaigns_paid', $e->getMessage());
        }
        $this->asStaff($this->appr)->post(self::ADMIN."/ads/{$id}/approve-free")->assertSessionHas('status', __('admin.ads.free_approved'));
        $this->assertSame('paid', $c->fresh()->status);
        $this->getJson('/api/v1/ads?placement=featured_provider')->assertJsonCount(1, 'data');
        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_rejection_message_edit_and_resubmit(): void
    {
        $this->setPrice('home_banner_app', '1000');
        $u = $this->person('+94700000954');
        $id = $this->submitted($u);
        $this->asStaff($this->publisher)->post(self::ADMIN."/ads/{$id}/decide", ['decision' => 'reject'])->assertSessionHasErrors('message');
        $this->asStaff($this->publisher)->post(self::ADMIN."/ads/{$id}/decide", ['decision' => 'reject', 'message' => 'Please remove the price claim'])->assertSessionHas('status', __('admin.ads.rejected'));
        $this->getJson("/api/v1/ad-campaigns/{$id}", $this->h($u))->assertJsonPath('status', 'rejected')->assertJsonPath('message', 'Please remove the price claim');
        $this->putJson("/api/v1/ad-campaigns/{$id}", $this->body(['title' => 'Fixed']), $this->h($u))->assertOk()->assertJsonPath('title', 'Fixed');
        $this->postJson("/api/v1/ad-campaigns/{$id}/submit", [], $this->h($u, true))->assertOk()->assertJsonPath('status', 'submitted')->assertJsonPath('message', null);
        $this->postJson("/api/v1/ad-campaigns/{$id}/cancel", [], $this->h($u))->assertOk()->assertJsonPath('status', 'cancelled');
    }

    public function test_staff_can_stop_a_running_advert_and_only_staff_can_restart_it(): void
    {
        $this->setPrice('featured_provider', '500');
        $u = $this->person('+94700000955');
        $id = $this->submitted($u, ['placement' => 'featured_provider']);
        $this->asStaff($this->publisher)->post(self::ADMIN."/ads/{$id}/decide", ['decision' => 'approve_free']);
        $this->asStaff($this->appr)->post(self::ADMIN."/ads/{$id}/approve-free");
        // Advertiser may pause and resume their own advert.
        $this->putJson("/api/v1/ad-campaigns/{$id}/paused", ['paused' => true], $this->h($u))->assertOk()->assertJsonPath('status', 'paused');
        $this->getJson('/api/v1/ads?placement=featured_provider')->assertJsonCount(0, 'data');
        $this->putJson("/api/v1/ad-campaigns/{$id}/paused", ['paused' => false], $this->h($u))->assertOk()->assertJsonPath('status', 'active');

        $mod = $this->member('mod@example.test', [StaffRole::Moderator]);
        $this->asStaff($mod)->post(self::ADMIN."/ads/{$id}/pause", ['paused' => '1'])->assertSessionHasErrors('reason');
        $this->asStaff($mod)->post(self::ADMIN."/ads/{$id}/pause", ['paused' => '1', 'reason' => 'Complaint: misleading'])->assertSessionHas('status', __('admin.ads.paused'));
        $this->getJson('/api/v1/ads?placement=featured_provider')->assertJsonCount(0, 'data');
        $this->get("/api/v1/ads/{$id}/creative")->assertNotFound();
        $this->putJson("/api/v1/ad-campaigns/{$id}/paused", ['paused' => false], $this->h($u))->assertStatus(409)->assertJsonPath('error.code', 'ads.staff_paused');
        $this->asStaff($mod)->post(self::ADMIN."/ads/{$id}/pause", ['paused' => '0'])->assertSessionHas('status', __('admin.ads.resumed'));
        $this->getJson('/api/v1/ads?placement=featured_provider')->assertJsonCount(1, 'data');
    }

    public function test_slots_are_never_oversold_and_district_targeting(): void
    {
        $this->setPrice('home_banner_app', '1000', 1);
        $a = $this->person('+94700000956');
        $b = $this->person('+94700000957');
        $first = $this->submitted($a, ['districts' => ['LK-11']]);
        $second = $this->submitted($b);
        $this->asStaff($this->publisher)->post(self::ADMIN."/ads/{$first}/decide", ['decision' => 'approve'])->assertSessionHas('status');
        $this->asStaff($this->publisher)->post(self::ADMIN."/ads/{$second}/decide", ['decision' => 'approve'])->assertSessionHasErrors(['action' => __('errors.ads.sold_out')]);
        $this->assertSame('submitted', AdCampaign::query()->find($second)->status);

        $c = AdCampaign::query()->find($first);
        $pid = $this->postJson("/api/v1/billing/invoices/{$c->invoice_id}/payments", ['method' => 'cash_deposit', 'amount' => '5000.00', 'paid_on' => now()->toDateString(), 'reference' => 'DEP-AD-2'], $this->h($a, true))->json('id');
        $this->asStaff($this->prep)->post(self::ADMIN."/billing/payments/{$pid}/decide", ['stage' => 'check', 'ok' => '1']);
        $this->getJson('/api/v1/ads?placement=home_banner_app&district=LK-11')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/ads?placement=home_banner_app&district=LK-12')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/ads?placement=home_banner_app')->assertJsonCount(0, 'data');
    }

    public function test_input_is_validated(): void
    {
        $this->setPrice('home_banner_app', '1000');
        $u = $this->person('+94700000958');
        $h = fn () => $this->h($u, true);
        $this->postJson('/api/v1/ad-campaigns', $this->body(['link_url' => 'http://example.test']), $h())->assertStatus(422)->assertJsonPath('error.code', 'ads.invalid_link');
        $this->postJson('/api/v1/ad-campaigns', $this->body(['link_url' => 'javascript:alert(1)']), $h())->assertStatus(422)->assertJsonPath('error.code', 'ads.invalid_link');
        $this->postJson('/api/v1/ad-campaigns', $this->body(['headline' => ['en' => '<script>x</script>']]), $h())->assertStatus(422)->assertJsonPath('error.code', 'ads.invalid_text');
        $this->postJson('/api/v1/ad-campaigns', $this->body(['headline' => ['en' => '', 'si' => '', 'ta' => '']]), $h())->assertStatus(422);
        $this->postJson('/api/v1/ad-campaigns', $this->body(['start_on' => now('Asia/Colombo')->subDay()->toDateString()]), $h())->assertStatus(422)->assertJsonPath('error.code', 'ads.invalid_dates');
        $this->postJson('/api/v1/ad-campaigns', $this->body(['end_on' => now('Asia/Colombo')->addDays(400)->toDateString()]), $h())->assertStatus(422)->assertJsonPath('error.code', 'ads.invalid_dates');
        $this->postJson('/api/v1/ad-campaigns', $this->body(['districts' => ['LK-99']]), $h())->assertStatus(422)->assertJsonPath('error.code', 'ads.invalid_district');
        // Submitting without an image; image not yet scanned cannot be approved.
        $id = $this->postJson('/api/v1/ad-campaigns', $this->body(), $h())->assertCreated()->json('id');
        $this->postJson("/api/v1/ad-campaigns/{$id}/submit", [], $h())->assertStatus(422)->assertJsonPath('error.code', 'ads.creative_required');
        $this->putJson("/api/v1/ad-campaigns/{$id}/creative", ['file_id' => $this->image($u, StoredFile::QUARANTINED)->id], $this->h($u))->assertOk();
        $this->postJson("/api/v1/ad-campaigns/{$id}/submit", [], $h())->assertOk();
        $this->asStaff($this->publisher)->post(self::ADMIN."/ads/{$id}/decide", ['decision' => 'approve'])->assertSessionHasErrors(['action' => __('errors.ads.creative_not_clean')]);
        $this->asStaff($this->publisher)->get(self::ADMIN."/ads/{$id}")->assertOk()->assertSee(__('admin.ads.image_not_scanned'));
    }

    public function test_other_people_and_staff_without_permission_are_refused(): void
    {
        $this->setPrice('home_banner_app', '1000');
        $owner = $this->person('+94700000959');
        $other = $this->person('+94700000960');
        $id = $this->submitted($owner);
        $this->getJson("/api/v1/ad-campaigns/{$id}", $this->h($other))->assertNotFound();
        $this->putJson("/api/v1/ad-campaigns/{$id}", $this->body(), $this->h($other))->assertNotFound();
        $this->postJson("/api/v1/ad-campaigns/{$id}/cancel", [], $this->h($other))->assertNotFound();
        $this->getJson('/api/v1/ad-campaigns', $this->h($other))->assertOk()->assertJsonCount(0, 'data');
        // Using someone else's profile header.
        $this->getJson('/api/v1/ad-campaigns', $this->as($other) + ['X-Actor-Id' => $owner->personalActor->id])->assertNotFound();
        // Another person's file cannot be attached.
        $own = $this->postJson('/api/v1/ad-campaigns', $this->body(), $this->h($other, true))->json('id');
        $this->putJson("/api/v1/ad-campaigns/{$own}/creative", ['file_id' => $this->image($owner)->id], $this->h($other))->assertNotFound();
        $this->getJson('/api/v1/ad-campaigns')->assertUnauthorized();

        $agent = $this->member('agent@example.test', [StaffRole::SupportAgent]);
        $this->asStaff($agent)->get(self::ADMIN.'/ads')->assertForbidden();
        $this->asStaff($agent)->post(self::ADMIN."/ads/{$id}/decide", ['decision' => 'approve'])->assertForbidden();
        $this->asStaff($this->prep)->post(self::ADMIN."/ads/{$id}/decide", ['decision' => 'approve'])->assertForbidden();
        $this->assertSame('submitted', AdCampaign::query()->find($id)->status);
    }

    public function test_new_campaigns_stop_when_advertising_is_switched_off(): void
    {
        $this->setPrice('home_banner_app', '1000');
        $u = $this->person('+94700000961');
        $draft = $this->postJson('/api/v1/ad-campaigns', $this->body(), $this->h($u, true))->assertCreated()->json('id');
        $this->publishConfig(['billing.invoicing_enabled' => true, 'module.advertising' => ['customer' => false, 'provider' => false, 'min_app_version' => '0.0.0']]);
        $this->postJson('/api/v1/ad-campaigns', $this->body(), $this->h($u, true))->assertForbidden()->assertJsonPath('error.code', 'feature.disabled');
        $this->postJson("/api/v1/ad-campaigns/{$draft}/submit", [], $this->h($u, true))->assertForbidden();
        // Existing work stays visible (CFG-05).
        $this->getJson("/api/v1/ad-campaigns/{$draft}", $this->h($u))->assertOk();
    }

    public function test_finance_adds_and_edits_advert_places_in_the_admin(): void
    {
        $this->asStaff($this->publisher)->post(self::ADMIN.'/ads/placements', $this->placementForm(null, ['code' => 'category_banner']))->assertForbidden();
        $this->asStaff($this->appr)->post(self::ADMIN.'/ads/placements', $this->placementForm(null, ['code' => 'Bad Code!']))->assertSessionHasErrors('code');
        $this->asStaff($this->appr)->post(self::ADMIN.'/ads/placements', $this->placementForm(null, ['code' => 'home_banner_app']))->assertSessionHasErrors('code');
        $this->asStaff($this->appr)->post(self::ADMIN.'/ads/placements', $this->placementForm(null, ['code' => 'x_banner', 'image_width' => 50]))->assertSessionHasErrors('image_width');
        $this->asStaff($this->appr)->post(self::ADMIN.'/ads/placements', $this->placementForm(null, ['code' => 'x_banner', 'name' => ['en' => '<b>x</b>']]))->assertSessionHasErrors('name.en');
        $this->asStaff($this->appr)->post(self::ADMIN.'/ads/placements', $this->placementForm(null, ['code' => 'category_banner', 'price_per_day' => '750.5']))
            ->assertSessionHas('status', __('admin.ads.placement_created'));
        $p = AdPlacement::query()->where('code', 'category_banner')->sole();
        $this->assertSame(['750.50', 1000, 250, 'both', 'කාණ්ඩ බැනරය'], [$p->price_per_day, $p->image_width, $p->image_height, $p->surface, $p->name['si']]);
        $this->asStaff($this->appr)->post(self::ADMIN."/ads/placements/{$p->id}", $this->placementForm($p, ['image_width' => 1200, 'name' => ['en' => 'Category top banner', 'si' => '', 'ta' => '']]))->assertSessionHas('status');
        $this->assertSame([1200, 'Category top banner'], [$p->fresh()->image_width, $p->fresh()->name['en']]);
        $this->assertDatabaseHas('audit_events', ['action' => 'ad_placement.created']);
        $this->asStaff($this->appr)->get(self::ADMIN.'/ads')->assertOk()->assertSee('Category top banner')->assertSee(__('admin.ads.rules_title'));
        $u = $this->person('+94700000962');
        $this->getJson('/api/v1/ad-placements', $this->h($u))->assertOk()->assertJsonPath('rules.max_days', 90)->assertJsonFragment(['code' => 'category_banner', 'for_sale' => true]);
    }

    public function test_rules_and_duration_discount_from_settings_and_price_is_kept_on_the_campaign(): void
    {
        $this->publishConfig(['ads.min_days' => 3, 'ads.max_days' => 10, 'ads.discount_from_days' => 7, 'ads.discount_percent' => 10, 'ads.terms' => ['en' => 'No false claims.', 'si' => '', 'ta' => '']]);
        $p = $this->setPrice('home_banner_app', '1000');
        $u = $this->person('+94700000963');
        $today = now('Asia/Colombo');
        $this->getJson('/api/v1/ad-placements', $this->h($u))->assertJsonPath('rules.discount_percent', 10)->assertJsonPath('rules.terms.en', 'No false claims.');
        $this->postJson('/api/v1/ad-campaigns', $this->body(['end_on' => $today->copy()->addDay()->toDateString()]), $this->h($u, true))->assertStatus(422)->assertJsonPath('error.code', 'ads.invalid_dates');
        $this->postJson('/api/v1/ad-campaigns', $this->body(['end_on' => $today->copy()->addDays(10)->toDateString()]), $this->h($u, true))->assertStatus(422);
        $short = $this->postJson('/api/v1/ad-campaigns', $this->body(), $this->h($u, true))->assertCreated()->assertJsonPath('price', '5000.00')->assertJsonPath('discount', '0.00');
        $id = $this->postJson('/api/v1/ad-campaigns', $this->body(['end_on' => $today->copy()->addDays(6)->toDateString()]), $this->h($u, true))
            ->assertCreated()->assertJsonPath('price', '6300.00')->assertJsonPath('discount', '700.00')->assertJsonPath('price_per_day', '1000.00')->json('id');
        $this->putJson("/api/v1/ad-campaigns/{$id}/creative", ['file_id' => $this->image($u)->id], $this->h($u))->assertOk();
        $this->postJson("/api/v1/ad-campaigns/{$id}/submit", [], $this->h($u, true))->assertOk();
        // Staff raise the price afterwards: the advertiser is still invoiced what they saw.
        $this->setPrice('home_banner_app', '2000');
        $this->asStaff($this->publisher)->post(self::ADMIN."/ads/{$id}/decide", ['decision' => 'approve'])->assertSessionHas('status');
        $inv = Invoice::query()->with('lines')->findOrFail(AdCampaign::query()->find($id)->invoice_id);
        $this->assertSame(['6300.00', '1000.00', '700.00', 7], [$inv->total, $inv->lines[0]->unit_price, $inv->lines[0]->discount, $inv->lines[0]->quantity]);
        $this->assertNotNull($short->json('id'));
    }

    public function test_a_profile_cannot_open_more_adverts_than_allowed(): void
    {
        $this->publishConfig(['ads.max_open_campaigns' => 1]);
        $this->setPrice('home_banner_app', '1000');
        $u = $this->person('+94700000964');
        $first = $this->postJson('/api/v1/ad-campaigns', $this->body(), $this->h($u, true))->assertCreated()->json('id');
        $this->postJson('/api/v1/ad-campaigns', $this->body(), $this->h($u, true))->assertStatus(409)->assertJsonPath('error.code', 'ads.too_many_open');
        $this->postJson("/api/v1/ad-campaigns/{$first}/cancel", [], $this->h($u))->assertOk();
        $this->postJson('/api/v1/ad-campaigns', $this->body(), $this->h($u, true))->assertCreated();
    }

    public function test_old_viewer_keys_are_deleted(): void
    {
        DB::table('ad_event_keys')->insert([['key' => str_repeat('a', 64), 'day' => now('Asia/Colombo')->subDays(9)->toDateString()], ['key' => str_repeat('b', 64), 'day' => now('Asia/Colombo')->toDateString()]]);
        $this->artisan('ironworks:ads-maintenance')->assertSuccessful();
        $this->assertSame([str_repeat('b', 64)], DB::table('ad_event_keys')->pluck('key')->all());
    }
}
