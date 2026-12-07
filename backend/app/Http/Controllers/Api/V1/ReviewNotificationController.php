<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Jobs\Services\RequestPresenter;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Reviews\Models\Review;
use App\Domain\Reviews\Services\ReviewService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Job completion, reviews (IW-041) and the in-app notification centre (IW-035), for the profile in X-Actor-Id. */
class ReviewNotificationController extends Controller
{
    public function __construct(private readonly ReviewService $reviews, private readonly NotificationService $notifications) {}

    private function ctx(Request $request): ActorContext
    {
        return $request->attributes->get(ActorContext::class);
    }

    public function complete(Request $request, string $requestId, RequestPresenter $present): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($present->request($this->reviews->complete($ctx->user, $ctx->actor, $requestId)->load('category'), app()->getLocale()));
    }

    public function review(Request $request, string $requestId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate(['rating' => ['required', 'integer', 'min:1', 'max:5'], 'body' => ['nullable', 'string', 'max:1000', 'not_regex:/[<>]/']]);

        return response()->json($this->reviews->create($ctx->user, $ctx->actor, $requestId, (int) $data['rating'], $data['body'] ?? null)->toPublic(), 201);
    }

    public function reply(Request $request, string $reviewId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate(['reply' => ['required', 'string', 'min:2', 'max:1000', 'not_regex:/[<>]/']]);

        return response()->json($this->reviews->reply($ctx->user, $ctx->actor, $reviewId, $data['reply'])->toPublic());
    }

    /** Reviews this provider received (including hidden ones, with the reason). */
    public function received(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        app(ActorAccess::class)->authorize($ctx->user, $ctx->actor, OrgAbility::ViewActivity, false);
        $list = Review::query()->where('provider_actor_id', $ctx->actor->id)->latest()->limit(100)->get();

        return response()->json(['data' => $list->map(fn (Review $r) => $r->toPublic() + ['hidden_reason' => $r->hidden_reason])->values(),
            'summary' => ReviewService::summary($ctx->actor->id)]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $res = $this->notifications->list($ctx->user, $ctx->actor);

        return response()->json(['data' => $res['items']->map(fn (Notification $n) => $n->toApi())->values(), 'unread' => $res['unread']]);
    }

    public function readAll(Request $request): Response
    {
        $ctx = $this->ctx($request);
        $this->notifications->readAll($ctx->user, $ctx->actor);

        return response()->noContent();
    }

    public function read(Request $request, string $notificationId): Response
    {
        $ctx = $this->ctx($request);
        $this->notifications->markRead($ctx->user, $ctx->actor, $notificationId);

        return response()->noContent();
    }
}
