<?php

namespace App\Domain\Property\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Property\Models\SavedSearch;
use App\Support\Api\DomainException;
use Illuminate\Support\Collection;

/**
 * Saved property searches with alerts (IW-097, WH-04). Filters are the same ones the public search accepts; an alert
 * says how many new listings match, at most once a day per search, and never names the owner.
 */
class SavedSearchService
{
    public const MIN_HOURS_BETWEEN_ALERTS = 20;

    public function __construct(
        private readonly ActorAccess $access,
        private readonly AuditLog $audit,
        private readonly NotificationService $notifications,
        private readonly ConfigService $config,
        private readonly PropertyService $property,
    ) {}

    /** @return Collection<int, SavedSearch> */
    public function mine(User $user, Actor $actor): Collection
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return SavedSearch::query()->where('actor_id', $actor->id)->where('module', 'property')->latest()->get();
    }

    /** @param array<string, mixed> $filters */
    public function create(User $user, Actor $actor, string $name, array $filters, bool $alerts): SavedSearch
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, true);
        $filters = self::clean($filters);
        if ($filters === []) {
            throw new DomainException('property.search_empty', 422);
        }
        $max = (int) $this->config->effectiveValues()['property.max_saved_searches'];
        if (SavedSearch::query()->where('actor_id', $actor->id)->where('module', 'property')->count() >= $max) {
            throw new DomainException('property.too_many_searches', 409);
        }
        $s = new SavedSearch;
        $s->forceFill(['actor_id' => $actor->id, 'created_by_user_id' => $user->id, 'module' => 'property', 'name' => $name, 'filters' => $filters,
            'alerts' => $alerts, 'checked_at' => now()])->save();
        $this->audit->record('saved_search.created', $user, $s, ['module' => 'property']);

        return $s;
    }

    /** @param array{name?: string, alerts?: bool} $d */
    public function update(User $user, Actor $actor, string $id, array $d): SavedSearch
    {
        $s = $this->own($user, $actor, $id);
        $s->forceFill(array_intersect_key($d, ['name' => 1, 'alerts' => 1]))->save();

        return $s;
    }

    public function delete(User $user, Actor $actor, string $id): void
    {
        $this->own($user, $actor, $id)->delete();
    }

    /** Hourly: tell each person how many new listings match their saved search since the last check. */
    public function alert(): int
    {
        $sent = 0;
        SavedSearch::query()->where('module', 'property')->where('alerts', true)->orderBy('checked_at')->chunkById(200, function ($batch) use (&$sent) {
            foreach ($batch as $s) {
                /** @var SavedSearch $s */
                if ($s->last_notified_at !== null && $s->last_notified_at->gt(now()->subHours(self::MIN_HOURS_BETWEEN_ALERTS))) {
                    continue;   // keep checked_at, so the next alert counts everything since the last one
                }
                $count = $this->property->search(self::clean($s->filters) + ['published_after' => $s->checked_at], 1)->total();
                $s->forceFill(['checked_at' => now()]);
                if ($count > 0) {
                    $this->notifications->notify($s->actor_id, 'saved_search_match', ['saved_search_id' => $s->id, 'title' => $s->name, 'count' => $count], 'ss-'.$s->id.'-'.now()->format('YmdH'));
                    $s->forceFill(['last_notified_at' => now()]);
                    $sent++;
                }
                $s->save();
            }
        });

        return $sent;
    }

    /**
     * Only the known public filters are kept (never an internal one such as published_after).
     *
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    public static function clean(array $f): array
    {
        $keep = ['district', 'town', 'category', 'purpose', 'min_area', 'max_area', 'max_rent', 'period', 'three_phase', 'truck_access', 'water', 'security',
            'office', 'verified', 'available_by', 'q', 'lat', 'lng', 'radius_km'];

        return array_filter(array_intersect_key($f, array_flip($keep)), fn ($v) => $v !== null && $v !== '' && $v !== false);
    }

    private function own(User $user, Actor $actor, string $id): SavedSearch
    {
        $this->access->authorize($user, $actor, OrgAbility::ViewActivity, false);

        return SavedSearch::query()->where('actor_id', $actor->id)->find($id) ?? throw new DomainException('not_found', 404);
    }
}
