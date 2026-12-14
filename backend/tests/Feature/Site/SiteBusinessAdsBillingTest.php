<?php

namespace Tests\Feature\Site;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdPlacement;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Services\BillingService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Files\Models\StoredFile;
use App\Domain\Identity\Enums\OrgRole;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\MembershipService;
use App\Domain\Identity\Services\OrganizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-051h: My business → adverts and invoices on the website. */
class SiteBusinessAdsBillingTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private User $adv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        config(['ironworks.otp.test_code' => '246810']);
        $this->publishConfig(['billing.invoicing_enabled' => true, 'billing.bank_account_number' => '0001112223', 'billing.bank_name' => 'Example Bank',
            'company.legal_name' => 'Example Platform (Pvt) Ltd', 'module.advertising' => ['customer' => true, 'provider' => true, 'min_app_version' => '0.0.0']]);
        app()->forgetInstance(FeatureGate::class);
        AdPlacement::query()->where('code', 'home_banner_app')->update(['price_per_day' => '1500.00', 'active' => true]);
        $this->adv = $this->withRole('+94700002801', 'ADVERTISER');
    }

    private function withRole(string $phone, string $role): User
    {
        $u = $this->person($phone);
        ActorRole::query()->create(['actor_id' => $u->personalActor->id, 'role' => $role, 'status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);

        return $u;
    }

    private function signIn(string $phone, bool $open = true): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
        if ($open) {
            $this->get(self::SITE.'/my-business')->assertOk();
        }
    }

    private function form(array $over = []): array
    {
        return $over + ['placement' => 'home_banner_app', 'title' => 'Steel gates promo', 'headline' => ['en' => 'Strong steel gates', 'si' => 'ශක්තිමත් වානේ ගේට්ටු', 'ta' => ''],
            'body' => ['en' => 'Made in Gampaha', 'si' => '', 'ta' => ''], 'link_url' => 'https://example.test/gates', 'districts' => ['LK-12'],
            'start_on' => '2027-03-02', 'end_on' => '2027-03-08'];
    }

    private function invoice(User $u): Invoice
    {
        return app(BillingService::class)->issue(null, $u->personalActor, 'advertising', [['description' => 'Home banner, 7 days', 'quantity' => 1, 'unit_price' => '10500.00', 'discount' => '0']]);
    }

    public function test_advert_draft_priced_by_server_needs_picture_then_submit_and_cancel(): void
    {
        $this->signIn('+94700002801');
        $this->get(self::SITE.'/my-business?lang=en')->assertOk()->assertSee('id="links-ADVERTISER"', false)->assertSee('id="links-billing"', false);
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-business/ads?lang={$l}")->assertOk()->assertSee(__('site.adw_none', [], $l))->assertHeader('Cache-Control');
        }
        $this->get(self::SITE.'/my-business/ads/new?lang=en')->assertOk()->assertSee('value="home_banner_app"', false)->assertSee('value="LK-12"', false);
        $this->post(self::SITE.'/my-business/ads', $this->form(['link_url' => 'http://example.test']))->assertSessionHasErrors('link_url');
        $this->post(self::SITE.'/my-business/ads', $this->form(['headline' => ['en' => '<b>x</b>', 'si' => '', 'ta' => '']]))->assertSessionHasErrors('headline.en');
        $this->post(self::SITE.'/my-business/ads', $this->form(['start_on' => '2027-02-20']))->assertSessionHasErrors('form'); // past date
        $this->post(self::SITE.'/my-business/ads', $this->form(['placement' => 'nope']))->assertSessionHasErrors('form');
        $this->post(self::SITE.'/my-business/ads', $this->form(['price' => '1.00']))->assertRedirect();
        $c = AdCampaign::query()->sole();
        $this->assertSame($this->adv->personalActor->id, $c->actor_id);
        $this->assertSame('10500.00', (string) $c->price); // 7 days × 1500, no client price
        $this->assertSame('draft', $c->status);

        $page = $this->get(self::SITE."/my-business/ads/{$c->id}?lang=en")->assertOk()->assertSee('id="needs-picture"', false)->getContent();
        $this->assertStringContainsString('Strong steel gates', $page);
        $this->post(self::SITE."/my-business/ads/{$c->id}/submit")->assertSessionHasErrors(['form' => __('errors.ads.creative_required')]);
        $this->post(self::SITE."/my-business/ads/{$c->id}", $this->form(['title' => 'Gates promo v2', 'end_on' => '2027-03-04']))->assertRedirect();
        $this->assertSame('4500.00', (string) $c->fresh()->price);

        $f = new StoredFile(['owner_actor_id' => $this->adv->personalActor->id, 'uploaded_by_user_id' => $this->adv->id, 'purpose' => 'ad_creative', 'mime' => 'image/png', 'declared_size_bytes' => 10, 'upload_expires_at' => now()]);
        $f->forceFill(['state' => StoredFile::QUARANTINED])->save();
        $c->forceFill(['creative_file_id' => $f->id])->save();
        $this->post(self::SITE."/my-business/ads/{$c->id}/submit")->assertSessionHas('status', __('site.adw_done_submit'));
        $this->assertSame('submitted', $c->fresh()->status);
        $this->post(self::SITE."/my-business/ads/{$c->id}", $this->form())->assertSessionHasErrors(['form' => __('errors.ads.not_editable')]);
        $this->post(self::SITE."/my-business/ads/{$c->id}/pause")->assertSessionHasErrors('form'); // not running
        $this->post(self::SITE."/my-business/ads/{$c->id}/cancel")->assertSessionHas('status', __('site.adw_done_cancel'));
        $this->assertSame('cancelled', $c->fresh()->status);
        $this->post(self::SITE."/my-business/ads/{$c->id}/explode")->assertNotFound();
    }

    public function test_module_off_hides_new_adverts_but_keeps_the_list(): void
    {
        $this->setModule('advertising', true, false);
        $this->signIn('+94700002801');
        $this->get(self::SITE.'/my-business/ads?lang=en')->assertOk()->assertSee('id="ads-off"', false)->assertDontSee(__('site.adw_new', [], 'en'));
        $this->get(self::SITE.'/my-business/ads/new')->assertNotFound();
        $this->post(self::SITE.'/my-business/ads', $this->form())->assertNotFound();
        $this->assertSame(0, AdCampaign::query()->count());
    }

    public function test_invoice_payment_is_recorded_for_staff_to_check(): void
    {
        $inv = $this->invoice($this->adv);
        $this->signIn('+94700002801');
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-business/billing?lang={$l}")->assertOk()->assertSee($inv->number)->assertSee(__('site.adw_inv_issued', [], $l));
        }
        $this->get(self::SITE."/my-business/invoices/{$inv->id}?lang=en")->assertOk()->assertSee('0001112223')
            ->assertSee('id="method-bank_transfer"', false)->assertSee('id="method-cash_deposit"', false)->assertDontSee('id="method-lankaqr"', false);
        $this->get(self::SITE."/my-business/invoices/{$inv->id}/print")->assertOk()->assertSee($inv->number)->assertHeader('Cache-Control', 'no-store, private');
        $this->get(self::SITE.'/my-business/billing/lankaqr.png')->assertNotFound(); // no approved QR

        $ok = ['method' => 'bank_transfer', 'amount' => '10500.00', 'paid_on' => '2027-03-01', 'reference' => 'TRX-123'];
        $this->post(self::SITE."/my-business/invoices/{$inv->id}/payments", ['method' => 'paypal'] + $ok)->assertSessionHasErrors('method');
        $this->post(self::SITE."/my-business/invoices/{$inv->id}/payments", ['method' => 'lankaqr'] + $ok)->assertSessionHasErrors(['form' => __('errors.billing.method_unavailable')]);
        $this->post(self::SITE."/my-business/invoices/{$inv->id}/payments", ['reference' => '<script>'] + $ok)->assertSessionHasErrors('reference');
        $this->post(self::SITE."/my-business/invoices/{$inv->id}/payments", ['amount' => '0'] + $ok)->assertSessionHasErrors('amount');
        $this->post(self::SITE."/my-business/invoices/{$inv->id}/payments", ['amount' => '99999.00'] + $ok)->assertSessionHasErrors('form');
        $this->post(self::SITE."/my-business/invoices/{$inv->id}/payments", ['paid_on' => '2027-03-05'] + $ok)->assertSessionHasErrors('paid_on');
        $this->post(self::SITE."/my-business/invoices/{$inv->id}/payments", $ok)->assertSessionHas('status', __('site.adw_payment_sent'));
        $p = Payment::query()->sole();
        $this->assertSame('bank_transfer', $p->method);
        $this->assertNotSame('confirmed', $p->status); // staff confirm, never the payer
        $this->assertSame('issued', $inv->fresh()->status);
        $this->get(self::SITE."/my-business/invoices/{$inv->id}?lang=en")->assertOk()->assertSee('TRX-123')->assertSee(__('site.adw_p_submitted', [], 'en'));

        $this->post(self::SITE.'/my-business/billing/profile', ['billing_name' => 'Gampaha Gates', 'billing_email' => 'not-an-email'])->assertSessionHasErrors('billing_email');
        $this->post(self::SITE.'/my-business/billing/profile', ['billing_name' => 'Gampaha Gates', 'address' => 'No 1, Gampaha', 'tax_id' => '123456789-7000'])->assertSessionHas('status');
        $this->get(self::SITE.'/my-business/billing')->assertOk()->assertSee('Gampaha Gates');
    }

    public function test_someone_elses_adverts_and_invoices_are_not_found(): void
    {
        $other = $this->withRole('+94700002802', 'ADVERTISER');
        $inv = $this->invoice($other);
        $c = new AdCampaign;
        $c->forceFill(['number' => 'AD-2027-OTHER1', 'actor_id' => $other->personalActor->id, 'placement_id' => AdPlacement::query()->where('code', 'home_banner_app')->value('id'),
            'title' => 'Other', 'headline' => ['en' => 'Other', 'si' => '', 'ta' => ''], 'body' => ['en' => '', 'si' => '', 'ta' => ''], 'districts' => [],
            'start_on' => '2027-03-02', 'end_on' => '2027-03-04', 'price' => '4500.00', 'price_per_day' => '1500.00', 'discount' => '0.00'])->save();

        $this->signIn('+94700002801');
        $this->get(self::SITE."/my-business/ads/{$c->id}")->assertNotFound();
        $this->post(self::SITE."/my-business/ads/{$c->id}", $this->form())->assertNotFound();
        $this->post(self::SITE."/my-business/ads/{$c->id}/cancel")->assertNotFound();
        $this->get(self::SITE."/my-business/invoices/{$inv->id}")->assertNotFound();
        $this->get(self::SITE."/my-business/invoices/{$inv->id}/print")->assertNotFound();
        $this->post(self::SITE."/my-business/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '1.00', 'paid_on' => '2027-03-01', 'reference' => 'TRX-1'])->assertNotFound();
        $this->get(self::SITE.'/my-business/ads')->assertOk()->assertDontSee('AD-2027-OTHER1');
        $this->get(self::SITE.'/my-business/billing')->assertOk()->assertDontSee($inv->number);
        $this->assertSame('draft', $c->fresh()->status);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_business_staff_without_billing_rights_cannot_open_ads_or_invoices(): void
    {
        $owner = $this->person('+94700002803');
        $org = app(OrganizationService::class)->create($owner, ['legal_name' => 'Kelani Gates', 'business_type' => 'other']);
        ActorRole::query()->create(['actor_id' => $org->actor->id, 'role' => 'ADVERTISER', 'status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $inv = app(BillingService::class)->issue(null, $org->actor, 'advertising', [['description' => 'Banner', 'quantity' => 1, 'unit_price' => '100.00', 'discount' => '0']]);
        $staff = $this->person('+94700002804');
        $members = app(MembershipService::class);
        $members->accept($staff, $members->invite($owner, $org, $staff, OrgRole::QuotationStaff));

        $this->signIn('+94700002804', false);
        $this->post(self::SITE.'/my-business/choose', ['actor_id' => $org->actor->id])->assertRedirect();
        $this->get(self::SITE.'/my-business')->assertOk();
        foreach (['/my-business/ads', '/my-business/ads/new', '/my-business/billing', "/my-business/invoices/{$inv->id}"] as $path) {
            $this->get(self::SITE.$path)->assertNotFound();
        }
        $this->post(self::SITE.'/my-business/ads', $this->form())->assertNotFound();
        $this->post(self::SITE."/my-business/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '100.00', 'paid_on' => '2027-03-01', 'reference' => 'TRX-9'])->assertNotFound();
        $this->assertSame(0, AdCampaign::query()->count() + Payment::query()->count());
    }

    public function test_suspended_profile_can_read_invoices_but_not_pay(): void
    {
        $inv = $this->invoice($this->adv);
        $this->signIn('+94700002801');
        $this->adv->personalActor->update(['status' => 'suspended']);
        $this->get(self::SITE."/my-business/invoices/{$inv->id}")->assertOk();
        $this->post(self::SITE."/my-business/invoices/{$inv->id}/payments", ['method' => 'bank_transfer', 'amount' => '100.00', 'paid_on' => '2027-03-01', 'reference' => 'TRX-9'])
            ->assertSessionHas('status', __('site.pt_read_only'));
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_signed_out_visitors_are_sent_to_sign_in(): void
    {
        $this->get(self::SITE.'/my-business/ads')->assertRedirect();
        $this->get(self::SITE.'/my-business/billing')->assertRedirect();
        $this->post(self::SITE.'/my-business/ads', $this->form())->assertRedirect();
        $this->assertSame(0, AdCampaign::query()->count());
    }
}
