<?php

namespace App\Domain\Config\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Models\ConfigVersion;
use App\Domain\Config\Support\ConfigRegistry;
use App\Domain\Staff\ChangeRequests\ChangeRequestService;
use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Support\Api\DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Settings lifecycle (CFG-07, CFG3-04): draft → validate → diff → submit → (publisher) approve →
 * published (immutable) → rollback = new draft from an older version. Never edits a published version.
 */
class ConfigService
{
    public function __construct(private readonly AuditLog $audit, private readonly ChangeRequestService $changes) {}

    public function active(): ?ConfigVersion
    {
        return ConfigVersion::query()->where('state', ConfigVersion::PUBLISHED)->where('effective_at', '<=', now())
            ->orderByDesc('version')->first();
    }

    /** @return array<string, mixed> every registry key with its live value */
    public function effectiveValues(?ConfigVersion $active = null): array
    {
        $active ??= $this->active();
        $values = ConfigRegistry::defaults();
        foreach (($active?->values ?? []) as $key => $value) {
            if (array_key_exists($key, $values) && ConfigRegistry::all()[$key]->validate($value)['ok']) {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    public function createDraft(StaffUser $staff, ?int $fromVersion = null): ConfigVersion
    {
        $this->require($staff, StaffPermission::ConfigDraft);
        $source = $fromVersion !== null
            ? ConfigVersion::query()->where('version', $fromVersion)->where('state', ConfigVersion::PUBLISHED)->first() ?? throw new DomainException('not_found', 404)
            : $this->active();

        return DB::transaction(function () use ($staff, $source, $fromVersion) {
            $draft = ConfigVersion::query()->create([
                'schema_version' => ConfigRegistry::SCHEMA_VERSION,
                'values' => $this->effectiveValues($source),
                'based_on_version' => $source?->version,
                'note' => $fromVersion !== null ? 'rollback to v'.$fromVersion : null,
                'created_by_staff_id' => $staff->id,
            ]);
            $this->audit->record($fromVersion !== null ? 'config.rollback_drafted' : 'config.draft_created', $staff, $draft, ['based_on' => $source?->version]);

            return $draft;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string> field errors (empty = saved)
     */
    public function updateDraft(StaffUser $staff, ConfigVersion $draft, array $input): array
    {
        $this->require($staff, StaffPermission::ConfigDraft);
        $this->assertOwnDraft($staff, $draft);
        $checked = ConfigRegistry::validate($input);
        if ($checked['errors'] !== []) {
            return $checked['errors'];
        }
        $draft->forceFill(['values' => array_merge($draft->values, $checked['values'])])->save();

        return [];
    }

    public function submit(StaffUser $staff, ConfigVersion $draft, string $reason, ?Carbon $effectiveAt): StaffChangeRequest
    {
        $this->assertOwnDraft($staff, $draft);
        if ($effectiveAt !== null && $effectiveAt->isPast()) {
            throw new DomainException('config.schedule_in_past', 422);
        }
        if ($this->changedKeys($draft) === []) {
            throw new DomainException('config.no_changes', 422);
        }

        return $this->changes->propose($staff, ConfigPublishHandler::KIND, [
            'config_version_id' => $draft->id,
            'effective_at' => $effectiveAt?->utc()->toIso8601String(),
        ], $reason);
    }

    public function discard(StaffUser $staff, ConfigVersion $draft): void
    {
        $this->assertOwnDraft($staff, $draft);
        $draft->forceFill(['state' => ConfigVersion::DISCARDED])->save();
        $this->audit->record('config.draft_discarded', $staff, $draft);
    }

    /** @return list<string> keys whose value differs from what is live now */
    public function changedKeys(ConfigVersion $draft): array
    {
        $live = $this->effectiveValues();
        $out = [];
        foreach ($draft->values as $key => $value) {
            // Compare canonically: the database (jsonb) may return object keys in another order.
            if (array_key_exists($key, $live) && self::canonical($live[$key]) !== self::canonical($value)) {
                $out[] = $key;
            }
        }

        return $out;
    }

    private static function canonical(mixed $v): string
    {
        $sort = function (mixed $x) use (&$sort): mixed {
            if (! is_array($x)) {
                return $x;
            }
            if (! array_is_list($x)) {
                ksort($x, SORT_STRING);
            }

            return array_map($sort, $x);
        };

        return (string) json_encode($sort($v), JSON_UNESCAPED_UNICODE);
    }

    private function assertOwnDraft(StaffUser $staff, ConfigVersion $draft): void
    {
        if ($draft->state !== ConfigVersion::DRAFT) {
            throw new DomainException('config.not_draft', 409);
        }
        if ($draft->created_by_staff_id !== $staff->id) {
            throw new DomainException('auth.forbidden', 403);
        }
    }

    private function require(StaffUser $staff, StaffPermission $permission): void
    {
        if (! $staff->hasPermission($permission)) {
            throw new DomainException('auth.forbidden', 403);
        }
    }
}
