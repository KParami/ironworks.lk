<?php

namespace Tests\Feature\Providers;

use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Providers\Models\ProviderProfile;
use App\Domain\Staff\Models\StaffUser;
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
use Tests\TestCase;

/** IW-030/031 acceptance: own profile, services with price basis, districts, public directory with public fields only. */
class ProvidersTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase, StaffTestHelpers;

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    /** A person with a SERVICE_PROVIDER role; $active simulates an approved verification. */
    private function provider(string $phone, bool $active = true): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'SERVICE_PROVIDER'], $this->h($u, true))->assertSuccessful();
        if ($active) {
            ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'SERVICE_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        }

        return $u;
    }

    private function listed(User $u, string $name = 'Perera Steel Works'): string
    {
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => $name, 'bio' => 'Gates and roofing since 2005.', 'years_experience' => 19,
            'team_size' => 6, 'base_district' => 'LK-12', 'published' => true], $this->h($u))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/services', ['services' => [
            ['category' => 'C.12', 'price_basis' => 'starting', 'price_amount' => '45000'],
            ['category' => 'B.03', 'price_basis' => 'hourly', 'price_amount' => '2500.50'],
            ['category' => 'D.05', 'price_basis' => 'quote_only'],
        ]], $this->h($u))->assertOk();
        $res = $this->putJson('/api/v1/me/provider-profile/areas', ['districts' => ['LK-11', 'LK-12']], $this->h($u))->assertOk()
            ->assertJsonPath('listed', true)->assertJsonPath('missing', []);

        return $res->json('profile.id');
    }

    private function staff(array $roles, string $email): StaffUser
    {
        $s = app(StaffAccountService::class)->create($email, 'Staff', self::phrase(), $roles);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();
        $this->flushSession();
        $now = now()->getTimestamp();
        $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);

        return $s;
    }

    public function test_provider_builds_a_profile_and_it_appears_in_the_directory_with_public_fields_only(): void
    {
        $u = $this->provider('+94700000980');
        $this->getJson('/api/v1/me/provider-profile', $this->h($u))->assertOk()->assertJsonPath('profile', null)->assertJsonPath('missing', ['profile']);
        $this->putJson('/api/v1/me/provider-profile/areas', ['districts' => ['LK-11']], $this->h($u))->assertStatus(409)->assertJsonPath('error.code', 'providers.profile_first');
        $id = $this->listed($u);

        $list = $this->getJson('/api/v1/providers?category=C.12&district=LK-11&locale=si')->assertOk()->assertJsonPath('meta.total', 1);
        $card = $list->json('data.0');
        $this->assertSame([$id, 'Perera Steel Works', 'ගම්පහ'], [$card['id'], $card['name'], $card['base_district']['name']]);
        $this->assertSame(['starting', '45000.00'], [$card['services'][0]['price_basis'], $card['services'][0]['price_amount']]);
        $this->assertNull($card['services'][2]['price_amount']);
        $this->assertNull($card['verification']);
        $json = (string) $list->getContent();
        foreach (['phone', 'nic', 'actor_id', '+94700000980', $u->personalActor->id, $u->id] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        // Family code finds leaves; other districts and services do not.
        $this->getJson('/api/v1/providers?category=C')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/providers?district=LK-21')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/providers?category=A.01')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/providers?q=perera')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/providers?q=gates')->assertJsonPath('meta.total', 1); // category title
        $this->getJson('/api/v1/providers/'.$id)->assertOk()->assertJsonPath('years_experience', 19);
        $this->getJson('/api/v1/providers?district=Colombo')->assertStatus(422);
    }

    public function test_unlisted_profiles_never_appear(): void
    {
        $pending = $this->provider('+94700000981', false); // verification not approved yet
        $this->listedExpectingMissing($pending, ['role_not_active']);
        $u = $this->provider('+94700000982');
        $id = $this->listed($u);
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => 'Perera Steel Works', 'published' => false], $this->h($u))->assertJsonPath('missing', ['not_published']);
        $this->getJson('/api/v1/providers')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/providers/'.$id)->assertNotFound();
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => 'Perera Steel Works', 'published' => true], $this->h($u));
        $this->getJson('/api/v1/providers')->assertJsonPath('meta.total', 1);
        // Suspended profile disappears.
        DB::table('actors')->where('id', $u->personalActor->id)->update(['status' => 'suspended']);
        $this->getJson('/api/v1/providers')->assertJsonPath('meta.total', 0);
    }

    private function listedExpectingMissing(User $u, array $missing): void
    {
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => 'Waiting Ltd', 'published' => true], $this->h($u))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/services', ['services' => [['category' => 'C.12', 'price_basis' => 'quote_only']]], $this->h($u))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/areas', ['districts' => ['LK-11']], $this->h($u))->assertOk()->assertJsonPath('missing', $missing);
        $this->getJson('/api/v1/providers')->assertJsonPath('meta.total', 0);
    }

    public function test_service_and_price_rules(): void
    {
        $u = $this->provider('+94700000983');
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => 'X Works', 'published' => true], $this->h($u))->assertOk();
        $put = fn (array $s) => $this->putJson('/api/v1/me/provider-profile/services', ['services' => $s], $this->h($u));
        $put([['category' => 'C.12', 'price_basis' => 'fixed']])->assertStatus(422)->assertJsonPath('error.code', 'providers.invalid_price');
        $put([['category' => 'C.12', 'price_basis' => 'quote_only', 'price_amount' => '100']])->assertStatus(422)->assertJsonPath('error.code', 'providers.invalid_price');
        $put([['category' => 'C.12', 'price_basis' => 'per_unit', 'price_amount' => '100']])->assertStatus(422)->assertJsonPath('error.code', 'providers.invalid_price');
        $put([['category' => 'C', 'price_basis' => 'quote_only']])->assertStatus(422); // a family is not a service
        $put([['category' => 'I.07', 'price_basis' => 'quote_only']])->assertStatus(422)->assertJsonPath('error.code', 'providers.invalid_category'); // materials are off
        $put([['category' => 'C.12', 'price_basis' => 'quote_only'], ['category' => 'C.12', 'price_basis' => 'quote_only']])->assertStatus(422)->assertJsonPath('error.code', 'providers.duplicate_service');
        $put([['category' => 'C.12', 'price_basis' => 'per_unit', 'price_amount' => '1500', 'unit' => 'sq ft', 'note' => 'Includes paint']])->assertOk()
            ->assertJsonPath('services.0.unit', 'sq ft');
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => '<b>x</b>', 'published' => true], $this->h($u))->assertStatus(422);
        $this->putJson('/api/v1/me/provider-profile/areas', ['districts' => ['LK-99']], $this->h($u))->assertStatus(422)->assertJsonPath('error.code', 'providers.invalid_district');
        // The database refuses an hourly price without an amount even if code were bypassed.
        $this->expectException(QueryException::class);
        DB::table('provider_services')->update(['price_basis' => 'hourly', 'price_amount' => null]);
    }

    public function test_only_the_profile_owner_with_a_provider_role_can_edit(): void
    {
        $customer = $this->person('+94700000984');
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => 'Not A Provider', 'published' => true], $this->h($customer))
            ->assertStatus(403)->assertJsonPath('error.code', 'providers.not_provider');
        $owner = $this->provider('+94700000985');
        $this->listed($owner);
        $other = $this->provider('+94700000986');
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => 'Hijack', 'published' => true], $this->as($other) + ['X-Actor-Id' => $owner->personalActor->id])->assertNotFound();
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => 'Hijack', 'published' => true])->assertUnauthorized();
        $this->assertSame('Perera Steel Works', ProviderProfile::query()->where('actor_id', $owner->personalActor->id)->sole()->public_name);
    }

    public function test_moderator_hides_a_profile_and_the_provider_sees_why(): void
    {
        $u = $this->provider('+94700000987');
        $id = $this->listed($u);
        $this->staff([StaffRole::SupportAgent], 'agent@example.test');
        $this->post(self::ADMIN."/providers/{$id}/hide", ['hide' => '1', 'reason' => 'x'])->assertForbidden();
        $this->staff([StaffRole::Moderator], 'mod@example.test');
        $this->get(self::ADMIN.'/providers')->assertOk()->assertSee('Perera Steel Works');
        $this->post(self::ADMIN."/providers/{$id}/hide", ['hide' => '1'])->assertSessionHasErrors('reason');
        $this->post(self::ADMIN."/providers/{$id}/hide", ['hide' => '1', 'reason' => 'Fake photos reported'])->assertSessionHas('status', __('admin.providers.hidden'));
        $this->getJson('/api/v1/providers')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/me/provider-profile', $this->h($u))->assertJsonPath('profile.hidden_reason', 'Fake photos reported')->assertJsonPath('missing', ['hidden_by_staff']);
        $this->post(self::ADMIN."/providers/{$id}/hide", ['hide' => '0'])->assertSessionHas('status', __('admin.providers.shown'));
        $this->getJson('/api/v1/providers')->assertJsonPath('meta.total', 1);
        $this->assertDatabaseHas('audit_events', ['action' => 'provider_profile.hidden']);
    }

    public function test_website_directory_and_profile_page_in_the_chosen_language(): void
    {
        $u = $this->provider('+94700000988');
        $id = $this->listed($u);
        $this->get('http://localhost/providers?lang=ta&category=C.12')->assertOk()->assertSee('Perera Steel Works')->assertSee(__('site.providers', [], 'ta'));
        $page = $this->get('http://localhost/providers/'.$id.'?lang=si')->assertOk()->assertSee('Gates and roofing since 2005.')
            ->assertSee(__('site.contact_note', [], 'si'))->assertSee(__('site.not_checked', [], 'si'));
        $this->assertStringNotContainsString('+94700000988', (string) $page->getContent());
        $this->get('http://localhost/providers/'.Str::uuid())->assertNotFound();
        $this->get('http://localhost/services?lang=en')->assertSee('/providers?category=C.12', false);
    }
}
