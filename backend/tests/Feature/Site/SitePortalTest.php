<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Enums\OrgRole;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\MembershipService;
use App\Domain\Identity\Services\OrganizationService;
use App\Http\Middleware\PortalActor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-051a: seller portal core on the website — choose a profile, dashboard per selling role, deny by default. */
class SitePortalTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private User $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ironworks.otp.test_code' => '246810']);
        Category::query()->where('module', 'materials')->update(['enabled' => true]);
        $this->setModule('materials', true, true);
        $this->supplier = $this->seller('+94700002101', 'MATERIAL_SUPPLIER');
        // A write route behind the portal guard, to prove the read-only rule before the work pages exist (IW-051b+).
        Route::middleware(['web', 'site', 'site.auth', 'portal'])->post('/_test/portal-write', fn () => 'written');
        app('router')->getRoutes()->refreshNameLookups();
    }

    private function seller(string $phone, string $role, bool $active = true): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => $role], $this->as($u, true) + ['X-Actor-Id' => $u->personalActor->id])->assertSuccessful();
        if ($active) {
            ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', $role)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        }
        $this->flushHeaders();

        return $u;
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
    }

    private function choose(string $actorId): void
    {
        $this->post(self::SITE.'/my-business/choose', ['actor_id' => $actorId])->assertRedirect(self::SITE.'/my-business');
    }

    public function test_guest_is_sent_to_sign_in(): void
    {
        $this->get(self::SITE.'/my-business')->assertRedirect(self::SITE.'/sign-in');
        $this->get(self::SITE.'/my-business/choose')->assertRedirect(self::SITE.'/sign-in');
        $this->post(self::SITE.'/my-business/choose', ['actor_id' => $this->supplier->personalActor->id])->assertRedirect(self::SITE.'/sign-in');
    }

    public function test_customer_without_selling_role_sees_how_to_start_and_cannot_choose(): void
    {
        $this->signIn('+94700002102');
        $me = User::query()->where('id', '!=', $this->supplier->id)->sole();
        $this->get(self::SITE.'/?lang=en')->assertOk()->assertDontSee('id="nav-portal"', false);
        $this->get(self::SITE.'/my-business')->assertRedirect(self::SITE.'/my-business/choose');
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-business/choose?lang={$l}")->assertOk()->assertSee(__('site.pt_none_title', [], $l))->assertSee('id="portal-none"', false);
        }
        $this->post(self::SITE.'/my-business/choose', ['actor_id' => $me->personalActor->id])->assertNotFound();
        $this->assertNull(session(PortalActor::SESSION_KEY));
    }

    public function test_supplier_chooses_profile_and_sees_dashboard_in_three_languages(): void
    {
        $this->signIn('+94700002101');
        $this->get(self::SITE.'/?lang=en')->assertOk()->assertSee('id="nav-portal"', false);
        $this->get(self::SITE.'/my-business/choose?lang=en')->assertOk()->assertSee('id="profile-'.$this->supplier->personalActor->id.'"', false)
            ->assertSee(__('site.pt_role_MATERIAL_SUPPLIER', [], 'en'))->assertSee(__('site.pt_status_active', [], 'en'));
        $this->choose($this->supplier->personalActor->id);
        foreach (['en', 'si', 'ta'] as $l) {
            $r = $this->get(self::SITE."/my-business?lang={$l}")->assertOk()->assertSee(__('site.pt_title', [], $l))
                ->assertSee('id="section-MATERIAL_SUPPLIER"', false)->assertSee(__('site.pt_st_orders_to_confirm', [], $l))
                ->assertSee(__('site.pt_st_quote_requests', [], $l))->assertSee('id="section-billing"', false)
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
                ->assertDontSee('id="section-SERVICE_PROVIDER"', false);
            $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
            $this->assertStringContainsString('noindex', (string) $r->headers->get('X-Robots-Tag'));
        }
    }

    public function test_one_selling_profile_opens_directly_without_choosing(): void
    {
        $this->signIn('+94700002101');
        $this->get(self::SITE.'/my-business?lang=en')->assertOk()->assertSee(__('site.pt_title', [], 'en'))->assertSee('id="section-MATERIAL_SUPPLIER"', false);
        $this->assertSame($this->supplier->personalActor->id, session(PortalActor::SESSION_KEY));
        $this->get(self::SITE.'/my-business?lang=en')->assertDontSee(__('site.pt_switch', [], 'en'));
        // A write never picks a profile by itself.
        session()->forget(PortalActor::SESSION_KEY);
        $this->post(self::SITE.'/_test/portal-write')->assertRedirect(self::SITE.'/my-business/choose');
        $this->assertNull(session(PortalActor::SESSION_KEY));
    }

    public function test_numbers_come_from_the_same_rules_as_the_app(): void
    {
        $sh = fn (bool $i = false) => $this->as($this->supplier, $i) + ['X-Actor-Id' => $this->supplier->personalActor->id];
        $p = $this->postJson('/api/v1/me/material-products', ['category' => 'I.01', 'name' => 'Steel box bar 1x1 inch', 'description' => 'Mild steel box bar, 20 ft lengths.',
            'attributes' => ['thickness' => '1.6 mm'], 'unit' => 'length', 'pricing' => 'fixed', 'price' => '2450.50', 'min_order' => '2',
            'district' => 'LK-12', 'collect' => true, 'delivery_fee' => '1500', 'low_stock_at' => '10'], $sh())->assertCreated()->json('id');
        $this->postJson("/api/v1/me/material-products/{$p}/stock", ['change' => '12', 'reason' => 'restock'], $sh())->assertCreated();
        $this->postJson("/api/v1/me/material-products/{$p}/publish", ['published' => true], $sh())->assertOk();
        $this->flushHeaders();
        $buyer = $this->person('+94700002103');
        $this->postJson("/api/v1/materials/{$p}/orders", ['quantity' => '3', 'fulfilment' => 'collect', 'site_district' => 'LK-12'], $this->as($buyer, true) + ['X-Actor-Id' => $buyer->personalActor->id])->assertCreated();
        $this->flushHeaders();

        $this->signIn('+94700002101');
        $this->choose($this->supplier->personalActor->id);
        $html = $this->get(self::SITE.'/my-business?lang=en')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#id="stat-orders_to_confirm"><dt>[^<]+</dt><dd>1</dd>#', $html);
        $this->assertMatchesRegularExpression('#id="stat-low_stock"><dt>[^<]+</dt><dd>1</dd>#', $html); // 12 - 3 = 9, alert at 10
        $this->assertMatchesRegularExpression('#id="stat-unpaid_invoices"><dt>[^<]+</dt><dd>0</dd>#', $html);
        $this->assertStringNotContainsString('+94700002103', $html);
    }

    public function test_someone_elses_profile_is_never_used(): void
    {
        $this->signIn('+94700002104');
        $this->post(self::SITE.'/my-business/choose', ['actor_id' => $this->supplier->personalActor->id])->assertNotFound();
        $this->post(self::SITE.'/my-business/choose', ['actor_id' => (string) Str::uuid()])->assertNotFound();
        $this->post(self::SITE.'/my-business/choose', ['actor_id' => 'not-a-uuid'])->assertSessionHasErrors('actor_id');
        // A forged session value is dropped and the person must choose again.
        $this->withSession([PortalActor::SESSION_KEY => $this->supplier->personalActor->id])->get(self::SITE.'/my-business')->assertRedirect(self::SITE.'/my-business/choose');
        $this->assertNull(session(PortalActor::SESSION_KEY));
    }

    public function test_business_member_loses_access_when_removed(): void
    {
        $owner = $this->person('+94700002105');
        $org = app(OrganizationService::class)->create($owner, ['legal_name' => 'Kelani Hardware', 'business_type' => 'other']);
        ActorRole::query()->create(['actor_id' => $org->actor->id, 'role' => 'MATERIAL_SUPPLIER', 'status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $staff = $this->person('+94700002106');
        $members = app(MembershipService::class);
        $members->accept($staff, $members->invite($owner, $org, $staff, OrgRole::QuotationStaff));

        $this->signIn('+94700002106');
        $this->get(self::SITE.'/my-business/choose?lang=en')->assertOk()->assertSee('Kelani Hardware')->assertSee(__('site.pt_business', [], 'en'));
        $this->choose($org->actor->id);
        $html = $this->get(self::SITE.'/my-business?lang=en')->assertOk()->assertSee('Kelani Hardware')->getContent();
        // Quotation staff may see activity but not billing.
        $this->assertStringNotContainsString('id="section-billing"', $html);

        $members->revoke($owner, Membership::query()->where('user_id', $staff->id)->sole());
        $this->get(self::SITE.'/my-business')->assertRedirect(self::SITE.'/my-business/choose');
        $this->get(self::SITE.'/my-business/choose?lang=en')->assertOk()->assertDontSee('Kelani Hardware');
    }

    public function test_suspended_profile_can_look_but_not_change_and_pending_role_is_marked(): void
    {
        $this->signIn('+94700002101');
        $this->choose($this->supplier->personalActor->id);
        $this->post(self::SITE.'/_test/portal-write')->assertOk()->assertSee('written');

        $this->supplier->personalActor->update(['status' => 'suspended']);
        $this->get(self::SITE.'/my-business?lang=en')->assertOk()->assertSee(__('site.pt_suspended', [], 'en'));
        $this->from(self::SITE.'/my-business')->post(self::SITE.'/_test/portal-write')->assertRedirect(self::SITE.'/my-business')
            ->assertSessionHas('status', __('site.pt_read_only', [], 'en'));

        $this->post(self::SITE.'/sign-out');
        $pending = $this->seller('+94700002107', 'SERVICE_PROVIDER', false);
        $this->signIn('+94700002107');
        $this->choose($pending->personalActor->id);
        $this->get(self::SITE.'/my-business?lang=en')->assertOk()->assertSee('id="section-SERVICE_PROVIDER"', false)
            ->assertSee(__('site.pt_status_pending_verification', [], 'en'))->assertSee(__('site.pt_pending_body', [], 'en'));
    }

    public function test_switched_off_module_is_shown_as_off_and_not_queried(): void
    {
        $this->setModule('materials', false, false);
        $this->signIn('+94700002101');
        $this->choose($this->supplier->personalActor->id);
        $this->get(self::SITE.'/my-business?lang=en')->assertOk()->assertSee('id="off-MATERIAL_SUPPLIER"', false)->assertDontSee('id="stat-orders_to_confirm"', false);
    }

    public function test_robots_file_keeps_the_portal_out_of_search(): void
    {
        $this->app['env'] = 'production';
        $this->get(self::SITE.'/robots.txt')->assertOk()->assertSee("Disallow: /my-\n", false);
    }
}
