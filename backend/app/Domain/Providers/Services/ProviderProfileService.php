<?php

namespace App\Domain\Providers\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Catalog\Models\Category;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Providers\Models\ProviderProfile;
use App\Domain\Providers\Models\ProviderService;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Support\Api\DomainException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * A provider's own public profile (IW-030, FR-DIS-04…07). Only people who may edit the profile (edit_profile) change it;
 * only service-provider profiles (active or awaiting verification) have one. Staff can hide a profile (moderation).
 */
class ProviderProfileService
{
    public const MAX_SERVICES = 30;

    public function __construct(private readonly ActorAccess $access, private readonly AuditLog $audit) {}

    public function get(User $user, Actor $actor): ?ProviderProfile
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return ProviderProfile::query()->with(['services.category', 'areas'])->where('actor_id', $actor->id)->first();
    }

    /** @param array<string, mixed> $data */
    public function saveProfile(User $user, Actor $actor, array $data): ProviderProfile
    {
        $this->editable($user, $actor);
        if (($data['base_district'] ?? null) !== null && ! isset(SriLankaGeo::DISTRICTS[$data['base_district']])) {
            throw new DomainException('providers.invalid_district', 422);
        }

        return DB::transaction(function () use ($user, $actor, $data) {
            $p = ProviderProfile::query()->where('actor_id', $actor->id)->lockForUpdate()->first() ?? new ProviderProfile;
            $p->forceFill([
                'actor_id' => $actor->id, 'public_name' => trim((string) $data['public_name']), 'bio' => ($b = trim((string) ($data['bio'] ?? ''))) === '' ? null : $b,
                'bio_locale' => $data['bio_locale'] ?? 'en', 'years_experience' => $data['years_experience'] ?? null, 'team_size' => $data['team_size'] ?? null,
                'base_district' => $data['base_district'] ?? null, 'published' => (bool) ($data['published'] ?? false),
            ])->save();
            $this->audit->record('provider_profile.saved', $user, $p, ['published' => $p->published]);

            return $this->fresh($p);
        });
    }

    /** Replace the whole list of offered services. @param list<array<string, mixed>> $items */
    public function saveServices(User $user, Actor $actor, array $items): ProviderProfile
    {
        $this->editable($user, $actor);
        if (count($items) > self::MAX_SERVICES) {
            throw new DomainException('providers.too_many_services', 422);
        }
        $codes = array_column($items, 'category');
        if (count($codes) !== count(array_unique($codes))) {
            throw new DomainException('providers.duplicate_service', 422);
        }
        $cats = Category::query()->whereIn('code', $codes)->where('level', 'leaf')->where('enabled', true)->where('module', 'service_request')->get()->keyBy('code');
        foreach ($items as $it) {
            if (! isset($cats[$it['category']])) {
                throw new DomainException('providers.invalid_category', 422);
            }
            $quote = $it['price_basis'] === 'quote_only';
            if ($quote !== (($it['price_amount'] ?? null) === null) || ($it['price_basis'] === 'per_unit' && trim((string) ($it['unit'] ?? '')) === '')) {
                throw new DomainException('providers.invalid_price', 422);
            }
        }

        return DB::transaction(function () use ($user, $actor, $items, $cats) {
            $p = $this->profileFor($actor);
            ProviderService::query()->where('profile_id', $p->id)->delete();
            foreach (array_values($items) as $i => $it) {
                (new ProviderService)->forceFill([
                    'profile_id' => $p->id, 'category_id' => $cats[$it['category']]->id, 'price_basis' => $it['price_basis'],
                    'price_amount' => ($it['price_amount'] ?? null) === null ? null : Money::fromCents(Money::toCents((string) $it['price_amount'])),
                    'unit' => ($u = trim((string) ($it['unit'] ?? ''))) === '' ? null : $u, 'note' => ($n = trim((string) ($it['note'] ?? ''))) === '' ? null : $n, 'sort_order' => $i,
                ])->save();
            }
            $this->audit->record('provider_profile.services_saved', $user, $p, ['count' => count($items)]);

            return $this->fresh($p);
        });
    }

    /** @param list<string> $districts */
    public function saveAreas(User $user, Actor $actor, array $districts): ProviderProfile
    {
        $this->editable($user, $actor);
        $districts = array_values(array_unique($districts));
        if (array_diff($districts, array_keys(SriLankaGeo::DISTRICTS)) !== []) {
            throw new DomainException('providers.invalid_district', 422);
        }

        return DB::transaction(function () use ($user, $actor, $districts) {
            $p = $this->profileFor($actor);
            DB::table('provider_areas')->where('profile_id', $p->id)->delete();
            DB::table('provider_areas')->insert(array_map(fn ($d) => ['profile_id' => $p->id, 'district' => $d], $districts));
            $this->audit->record('provider_profile.areas_saved', $user, $p, ['districts' => $districts]);

            return $this->fresh($p);
        });
    }

    public function hide(StaffUser $staff, string $profileId, ?string $reason): ProviderProfile
    {
        if (! $staff->hasPermission(StaffPermission::ModerationAct)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $p = ProviderProfile::query()->find($profileId) ?? throw new DomainException('not_found', 404);
        $hide = $reason !== null && trim($reason) !== '';
        $p->forceFill(['hidden_at' => $hide ? now() : null, 'hidden_reason' => $hide ? trim($reason) : null, 'hidden_by_staff_id' => $hide ? $staff->id : null])->save();
        $this->audit->record($hide ? 'provider_profile.hidden' : 'provider_profile.unhidden', $staff, $p, []);

        return $p;
    }

    /** Why a profile is not shown in public (empty = it is shown). @return list<string> */
    public static function missing(?ProviderProfile $p): array
    {
        if ($p === null) {
            return ['profile'];
        }
        $out = [];
        if (! $p->published) {
            $out[] = 'not_published';
        }
        if ($p->services->isEmpty()) {
            $out[] = 'no_services';
        }
        if ($p->areas->isEmpty()) {
            $out[] = 'no_areas';
        }
        if (! $p->actor->hasActiveRole(Role::ServiceProvider)) {
            $out[] = 'role_not_active';
        }
        if ($p->actor->isSuspended()) {
            $out[] = 'suspended';
        }
        if ($p->hidden_at !== null) {
            $out[] = 'hidden_by_staff';
        }

        return $out;
    }

    private function editable(User $user, Actor $actor): void
    {
        $this->access->authorize($user, $actor, OrgAbility::EditProfile);
        $isProvider = $actor->roles()->where('role', Role::ServiceProvider->value)
            ->whereIn('status', [ActorRole::STATUS_ACTIVE, ActorRole::STATUS_PENDING_VERIFICATION])->exists();
        if (! $isProvider) {
            throw new DomainException('providers.not_provider', 403);
        }
    }

    private function profileFor(Actor $actor): ProviderProfile
    {
        return ProviderProfile::query()->where('actor_id', $actor->id)->lockForUpdate()->first() ?? throw new DomainException('providers.profile_first', 409);
    }

    private function fresh(ProviderProfile $p): ProviderProfile
    {
        return $p->fresh(['services.category', 'areas', 'actor']);
    }
}
