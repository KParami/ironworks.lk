<?php

namespace App\Http\Resources;

use App\Domain\Identity\Enums\OwnerType;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Identity\Support\ActorModes;
use App\Domain\Verification\Services\VerificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Private view of the signed-in user (docs/api/openapi Me). Phone is masked; no hashes, no BR numbers.
 *
 * @property User $resource
 */
class MeResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $user = $this->resource;
        $actors = app(ActorAccess::class)->actorsFor($user)->load('roles', 'organization');

        return [
            'id' => $user->id,
            'preferred_locale' => $user->preferred_locale,
            'display_name' => $user->profile?->display_name,
            'status' => $user->status,
            'deletion_due_at' => $user->deletion_due_at?->utc()->toIso8601String(),
            'phone_masked' => $user->maskedPhone(),
            // Notification channels (IW-106): the verified address only; a pending one is shown so the app can say "check your email".
            'email' => $user->email,
            'email_pending' => $user->pending_email,
            'notify_sms' => (bool) $user->notify_sms,
            'notify_email' => (bool) $user->notify_email,
            'actors' => $actors->map(fn (Actor $a) => [
                'id' => $a->id,
                'type' => $a->owner_type->value,
                'organization_id' => $a->organization_id,
                'display_name' => $a->owner_type === OwnerType::Organization
                    ? $a->organization->displayName()
                    : $user->profile?->display_name,
                'status' => $a->status,
                'available_modes' => ActorModes::available($a),
                'provider_status' => ActorModes::providerStatus($a),
                'roles' => $a->roles->map(fn ($r) => [
                    'role' => $r->role->value,
                    'status' => $r->status,
                    // What was checked and when (TRUST5-01); never the documents themselves.
                    'verification_scope' => VerificationService::publicScope($a->id, $r->role->value),
                ])->values(),
            ])->values(),
        ];
    }
}
