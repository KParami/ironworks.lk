<?php

namespace App\Domain\Providers\Services;

use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Providers\Models\ProviderProfile;
use App\Domain\Reviews\Models\Review;
use App\Domain\Reviews\Services\ReviewService;
use App\Domain\Verification\Services\VerificationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Public provider directory (IW-031, FR-DIS-01…03). Only listed profiles: published, active service-provider role,
 * profile not suspended, not hidden by staff, at least one service and one district. Public fields only — never phone,
 * NIC, exact address, documents or the internal profile ID.
 */
class DirectoryService
{
    public function listed(): Builder
    {
        return ProviderProfile::query()->where('published', true)->whereNull('hidden_at')
            ->whereHas('services')->whereHas('areas')
            ->whereHas('actor', fn ($a) => $a->where('status', Actor::STATUS_ACTIVE)
                ->whereHas('roles', fn ($r) => $r->where('role', Role::ServiceProvider->value)->where('status', ActorRole::STATUS_ACTIVE)));
    }

    public function search(?string $category, ?string $district, ?string $q, int $perPage = 20): LengthAwarePaginator
    {
        $query = $this->listed()->with(['services.category', 'areas']);
        if ($category !== null) {
            $query->whereHas('services.category', fn ($c) => $c->where('code', $category)->orWhere(fn ($f) => $f->whereHas('parent', fn ($p) => $p->where('code', $category))));
        }
        if ($district !== null) {
            $query->whereHas('areas', fn ($a) => $a->where('district', $district));
        }
        $q = trim((string) $q);
        if ($q !== '') {
            $like = '%'.addcslashes(mb_substr($q, 0, 60), '%_\\').'%';
            $query->where(fn ($w) => $w->where('public_name', 'ILIKE', $like)
                ->orWhereHas('services.category', fn ($c) => $c->whereRaw('title::text ILIKE ?', [$like])->orWhereRaw('synonyms::text ILIKE ?', [$like])));
        }

        return $query->orderByDesc('updated_at')->paginate($perPage);
    }

    /** @return list<array<string, mixed>> recent visible reviews, no customer identity */
    public function reviews(ProviderProfile $p): array
    {
        return Review::query()->where('provider_actor_id', $p->actor_id)->whereNull('hidden_at')->latest()->limit(20)->get()
            ->map(fn (Review $r) => $r->toPublic())->values()->all();
    }

    public function find(string $id): ?ProviderProfile
    {
        return $this->listed()->with(['services.category', 'areas'])->find($id);
    }

    /** @return array<string, mixed> */
    public function toPublic(ProviderProfile $p, string $locale): array
    {
        $districts = $p->areas->pluck('district')->all();

        return [
            'id' => $p->id,
            'name' => $p->public_name,
            'bio' => $p->bio,
            'bio_locale' => $p->bio_locale,
            'years_experience' => $p->years_experience,
            'team_size' => $p->team_size,
            'base_district' => $p->base_district === null ? null : ['code' => $p->base_district, 'name' => SriLankaGeo::DISTRICTS[$p->base_district][$locale] ?? $p->base_district],
            'districts' => array_map(fn ($d) => ['code' => $d, 'name' => SriLankaGeo::DISTRICTS[$d][$locale] ?? $d], $districts),
            'services' => $p->services->map(fn ($s) => $s->toApi($locale))->values()->all(),
            // What our team checked and when — never the documents (TRUST5-01/03). Sponsored ≠ verified.
            'verification' => VerificationService::publicScope($p->actor_id, Role::ServiceProvider->value),
            // Reviews come only from customers who accepted this provider's quote and completed the job (FR-TRU-01).
            'rating' => ReviewService::summary($p->actor_id),
        ];
    }
}
