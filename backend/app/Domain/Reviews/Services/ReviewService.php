<?php

namespace App\Domain\Reviews\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Jobs\Models\Quote;
use App\Domain\Jobs\Models\ServiceRequest;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Reviews\Models\Review;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Support\Api\DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Reviews (IW-041, FR-TRU-01/02): only after a real job — the customer accepted this provider's quote and marked the
 * job completed. One review per job; the provider may reply once; no payment can buy or remove a review.
 */
class ReviewService
{
    public function __construct(private readonly ActorAccess $access, private readonly AuditLog $audit, private readonly NotificationService $notifications) {}

    public function complete(User $user, Actor $actor, string $requestId): ServiceRequest
    {
        $this->access->authorize($user, $actor, OrgAbility::ConfirmAwards);
        $r = ServiceRequest::query()->where('customer_actor_id', $actor->id)->find($requestId) ?? throw new DomainException('not_found', 404);
        if ($r->status !== 'awarded') {
            throw new DomainException('reviews.not_awarded', 409);
        }
        if ($r->completed_at === null) {
            $r->forceFill(['completed_at' => now()])->save();
            $this->audit->record('request.completed', $user, $r, []);
        }

        return $r;
    }

    public function create(User $user, Actor $actor, string $requestId, int $rating, ?string $body): Review
    {
        $this->access->authorize($user, $actor, OrgAbility::ConfirmAwards);

        return DB::transaction(function () use ($user, $actor, $requestId, $rating, $body) {
            $r = ServiceRequest::query()->where('customer_actor_id', $actor->id)->lockForUpdate()->find($requestId) ?? throw new DomainException('not_found', 404);
            if ($r->status !== 'awarded' || $r->completed_at === null) {
                throw new DomainException('reviews.not_completed', 409);
            }
            $q = Quote::query()->findOrFail($r->awarded_quote_id);
            if (Review::query()->where('quote_id', $q->id)->exists()) {
                throw new DomainException('reviews.already_reviewed', 409);
            }
            $rev = new Review;
            $rev->forceFill(['quote_id' => $q->id, 'request_id' => $r->id, 'provider_actor_id' => $q->provider_actor_id, 'customer_actor_id' => $actor->id,
                'rating' => $rating, 'body' => ($b = trim((string) $body)) === '' ? null : $b])->save();
            $this->audit->record('review.created', $user, $rev, ['rating' => $rating]);
            $this->notifications->notify($q->provider_actor_id, 'new_review', ['request_id' => $r->id, 'title' => mb_substr($r->title, 0, 80), 'rating' => $rating]);

            return $rev;
        });
    }

    public function reply(User $user, Actor $actor, string $reviewId, string $text): Review
    {
        $this->access->authorize($user, $actor, OrgAbility::EditProfile);

        return DB::transaction(function () use ($user, $actor, $reviewId, $text) {
            $rev = Review::query()->where('provider_actor_id', $actor->id)->lockForUpdate()->find($reviewId) ?? throw new DomainException('not_found', 404);
            if ($rev->reply !== null) {
                throw new DomainException('reviews.already_replied', 409);
            }
            $rev->forceFill(['reply' => trim($text), 'replied_at' => now()])->save();
            $this->audit->record('review.replied', $user, $rev, []);
            $this->notifications->notify($rev->customer_actor_id, 'review_reply', ['request_id' => $rev->request_id]);

            return $rev;
        });
    }

    public function hide(StaffUser $staff, string $reviewId, ?string $reason): Review
    {
        if (! $staff->hasPermission(StaffPermission::ModerationAct)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $rev = Review::query()->find($reviewId) ?? throw new DomainException('not_found', 404);
        $hide = $reason !== null && trim($reason) !== '';
        $rev->forceFill(['hidden_at' => $hide ? now() : null, 'hidden_reason' => $hide ? trim($reason) : null])->save();
        $this->audit->record($hide ? 'review.hidden' : 'review.unhidden', $staff, $rev, []);

        return $rev;
    }

    /** @return array{average: string|null, count: int} average with one decimal, as a string */
    public static function summary(string $providerActorId): array
    {
        $row = Review::query()->where('provider_actor_id', $providerActorId)->whereNull('hidden_at')->selectRaw('count(*) AS n, round(avg(rating)::numeric, 1) AS a')->first();

        return ['average' => $row->n > 0 ? (string) $row->a : null, 'count' => (int) $row->n];
    }
}
