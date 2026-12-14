<?php

namespace Tests\Feature\Site;

use App\Domain\Identity\Enums\OrgRole;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Services\MembershipService;
use App\Domain\Identity\Services\OrganizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-051j: start selling on the website — add a selling role to yourself or a business you manage. */
class SiteStartSellingTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ironworks.otp.test_code' => '246810']);
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
    }

    public function test_a_customer_adds_the_services_role_and_lands_in_my_business(): void
    {
        $u = $this->person('+94700003001');
        $actor = $u->personalActor;
        $this->signIn('+94700003001');
        $this->get(self::SITE.'/my-business/choose')->assertOk()->assertSee('id="start-selling"', false);
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-business/start?lang={$l}")->assertOk()->assertSee(__('site.ss_title', [], $l))
                ->assertSee('id="role-'.$actor->id.'-SERVICE_PROVIDER"', false)
                ->assertDontSee('id="role-'.$actor->id.'-MATERIAL_SUPPLIER"', false); // materials module is off
        }
        $this->post(self::SITE.'/my-business/start', ['actor_id' => $actor->id, 'role' => 'MATERIAL_SUPPLIER'])->assertNotFound();
        $this->post(self::SITE.'/my-business/start', ['actor_id' => $actor->id, 'role' => 'WORKER'])->assertSessionHasErrors('role');
        $this->post(self::SITE.'/my-business/start', ['actor_id' => $actor->id, 'role' => 'SERVICE_PROVIDER'])
            ->assertRedirect(route('site.portal.home'))->assertSessionHas('status', __('site.ss_added_pending'));
        $this->assertSame(ActorRole::STATUS_PENDING_VERIFICATION, ActorRole::query()->where('actor_id', $actor->id)->where('role', 'SERVICE_PROVIDER')->value('status'));
        $this->get(self::SITE.'/my-business?lang=en')->assertOk()->assertSee(__('site.pt_status_pending_verification', [], 'en'))->assertSee('id="add-role"', false);
        // Twice is harmless.
        $this->post(self::SITE.'/my-business/start', ['actor_id' => $actor->id, 'role' => 'SERVICE_PROVIDER'])->assertRedirect();
        $this->assertSame(1, ActorRole::query()->where('actor_id', $actor->id)->where('role', 'SERVICE_PROVIDER')->count());
    }

    public function test_advertising_role_is_active_at_once_when_the_module_is_on(): void
    {
        $this->setModule('advertising', true, true);
        $u = $this->person('+94700003002');
        $this->signIn('+94700003002');
        $this->post(self::SITE.'/my-business/start', ['actor_id' => $u->personalActor->id, 'role' => 'ADVERTISER'])->assertSessionHas('status', __('site.ss_added_active'));
        $this->assertSame(ActorRole::STATUS_ACTIVE, ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'ADVERTISER')->value('status'));
    }

    public function test_cannot_add_roles_to_someone_elses_profile_or_without_business_rights(): void
    {
        $other = $this->person('+94700003003');
        $owner = $this->person('+94700003004');
        $org = app(OrganizationService::class)->create($owner, ['legal_name' => 'Kelani Gates', 'business_type' => 'other']);
        $staff = $this->person('+94700003005');
        $members = app(MembershipService::class);
        $members->accept($staff, $members->invite($owner, $org, $staff, OrgRole::QuotationStaff));

        $this->signIn('+94700003005');
        $this->get(self::SITE.'/my-business/start')->assertOk()->assertDontSee('id="start-'.$org->actor->id.'"', false);
        $this->post(self::SITE.'/my-business/start', ['actor_id' => $org->actor->id, 'role' => 'SERVICE_PROVIDER'])->assertNotFound();
        $this->post(self::SITE.'/my-business/start', ['actor_id' => $other->personalActor->id, 'role' => 'SERVICE_PROVIDER'])->assertNotFound();
        $this->assertSame(0, ActorRole::query()->whereIn('actor_id', [$org->actor->id, $other->personalActor->id])->where('role', 'SERVICE_PROVIDER')->count());
    }

    public function test_business_owner_adds_a_role_to_the_business(): void
    {
        $owner = $this->person('+94700003006');
        $org = app(OrganizationService::class)->create($owner, ['legal_name' => 'Kelani Gates', 'business_type' => 'other']);
        $this->signIn('+94700003006');
        $this->get(self::SITE.'/my-business/start')->assertOk()->assertSee('id="start-'.$org->actor->id.'"', false);
        $this->post(self::SITE.'/my-business/start', ['actor_id' => $org->actor->id, 'role' => 'SERVICE_PROVIDER'])->assertRedirect(route('site.portal.home'));
        $this->assertSame(1, ActorRole::query()->where('actor_id', $org->actor->id)->where('role', 'SERVICE_PROVIDER')->count());
    }

    public function test_suspended_profile_cannot_add_roles(): void
    {
        $u = $this->person('+94700003007');
        $this->signIn('+94700003007');
        $u->personalActor->update(['status' => 'suspended']);
        $this->post(self::SITE.'/my-business/start', ['actor_id' => $u->personalActor->id, 'role' => 'SERVICE_PROVIDER'])->assertSessionHas('status', __('site.pt_read_only'));
        $this->assertSame(0, ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'SERVICE_PROVIDER')->count());
    }

    public function test_signed_out_visitors_are_sent_to_sign_in(): void
    {
        $this->get(self::SITE.'/my-business/start')->assertRedirect();
    }
}
