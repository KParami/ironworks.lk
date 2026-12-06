<?php

namespace App\Domain\Config\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Models\ConfigVersion;
use App\Domain\Config\Support\ConfigRegistry;
use App\Domain\Staff\ChangeRequests\ChangeHandler;
use App\Domain\Staff\ChangeRequests\ProposalAware;
use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Support\Api\DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Publishing a settings version: editor proposes, a different publisher approves (CFG3-04/05). */
class ConfigPublishHandler implements ChangeHandler, ProposalAware
{
    public const KIND = 'config.publish';

    public function __construct(private readonly AuditLog $audit) {}

    public function kind(): string
    {
        return self::KIND;
    }

    public function proposePermission(): StaffPermission
    {
        return StaffPermission::ConfigDraft;
    }

    public function approvePermission(): StaffPermission
    {
        return StaffPermission::ConfigApprove;
    }

    public function prepare(StaffUser $maker, array $payload): array
    {
        $draft = ConfigVersion::query()->find((string) ($payload['config_version_id'] ?? ''));
        if ($draft === null || $draft->state !== ConfigVersion::DRAFT || $draft->created_by_staff_id !== $maker->id) {
            throw new DomainException('config.not_draft', 409);
        }
        if (ConfigRegistry::validate($draft->values)['errors'] !== []) {
            throw new DomainException('config.invalid', 422);
        }
        $effective = $payload['effective_at'] ?? null;

        return [['config_version_id' => $draft->id, 'effective_at' => is_string($effective) ? $effective : null], null];
    }

    public function proposed(StaffChangeRequest $request): void
    {
        ConfigVersion::query()->whereKey($request->payload['config_version_id'])
            ->update(['state' => ConfigVersion::PENDING, 'change_request_id' => $request->id, 'updated_at' => now()]);
    }

    public function apply(StaffChangeRequest $request, StaffUser $checker): void
    {
        DB::select('SELECT pg_advisory_xact_lock(?)', [7_202_101]); // one publish at a time → unique, gap-free numbers
        $draft = ConfigVersion::query()->lockForUpdate()->find($request->payload['config_version_id']);
        if ($draft === null || $draft->state !== ConfigVersion::PENDING) {
            throw new DomainException('config.not_draft', 409);
        }
        if (ConfigRegistry::validate($draft->values)['errors'] !== []) {
            throw new DomainException('config.invalid', 422); // registry changed since the draft
        }
        $next = (int) ConfigVersion::query()->max('version') + 1;
        $effective = $request->payload['effective_at'] !== null ? Carbon::parse($request->payload['effective_at']) : now();
        $draft->forceFill([
            'state' => ConfigVersion::PUBLISHED, 'version' => $next,
            'published_at' => now(), 'effective_at' => $effective->isPast() ? now() : $effective,
        ])->save();
        $this->audit->record('config.published', $checker, $draft, ['version' => $next, 'maker_id' => $request->maker_staff_id, 'effective_at' => $draft->effective_at->toIso8601String()]);
    }

    public function closed(StaffChangeRequest $request, string $newState): void
    {
        ConfigVersion::query()->whereKey($request->payload['config_version_id'])->where('state', ConfigVersion::PENDING)
            ->update(['state' => $newState === StaffChangeRequest::CANCELLED ? ConfigVersion::DRAFT : ConfigVersion::REJECTED, 'change_request_id' => null, 'updated_at' => now()]);
    }

    public function describe(StaffChangeRequest $request): string
    {
        $draft = ConfigVersion::query()->find($request->payload['config_version_id']);
        $keys = $draft !== null ? app(ConfigService::class)->changedKeys($draft) : [];
        $when = $request->payload['effective_at'] !== null
            ? Carbon::parse($request->payload['effective_at'])->timezone((string) config('ironworks.display_timezone'))->format('Y-m-d H:i')
            : __('admin.config.immediately');

        return __('admin.config.publish_summary', ['count' => count($keys), 'when' => $when]);
    }

    public function detailUrl(StaffChangeRequest $request): ?string
    {
        return route('admin.settings.draft', $request->payload['config_version_id']);
    }
}
