<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Rentals\Services\RentalPresenter;
use App\Domain\Trust\Models\ActorBlock;
use App\Domain\Trust\Models\SafetyReport;
use App\Domain\Trust\Services\SafetyService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Report and block (IW-095). Everything acts for X-Actor-Id. */
class SafetyController extends Controller
{
    public function __construct(private readonly SafetyService $safety) {}

    private function ctx(Request $request): ActorContext
    {
        return $request->attributes->get(ActorContext::class);
    }

    /**
     * The reporter sees only that a report was received and later reviewed — never what happened to the other side.
     *
     * @return array<string, mixed>
     */
    public static function present(SafetyReport $r): array
    {
        return ['id' => $r->id, 'number' => $r->number, 'target_type' => $r->target_type, 'target_id' => $r->target_id, 'reason' => $r->reason,
            'messages_attached' => $r->evidence !== null,
            'status' => in_array($r->status, SafetyReport::OPEN, true) ? 'received' : 'reviewed',
            'created_at' => $r->created_at->utc()->toIso8601ZuluString(), 'reviewed_at' => $r->resolved_at?->utc()->toIso8601ZuluString()];
    }

    /** @return array<string, mixed> */
    public static function targetRules(): array
    {
        return [
            'target_type' => ['required', Rule::in([...array_keys(SafetyService::TARGETS), 'conversation'])], 'target_id' => ['required', 'uuid'],
            'conversation_kind' => ['required_if:target_type,conversation', 'nullable', Rule::in(array_keys(SafetyService::CONVERSATIONS))],
        ];
    }

    public function report(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate([
            ...$this->targetRules(),
            'reason' => ['required', Rule::in(SafetyService::REASONS)], 'details' => ['nullable', 'string', 'max:2000', 'not_regex:/[<>]/'],
            'include_messages' => ['nullable', 'boolean'],
        ]);

        return response()->json(self::present($this->safety->report($ctx->user, $ctx->actor, $d)), 201);
    }

    public function myReports(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->safety->myReports($ctx->user, $ctx->actor)->map(fn (SafetyReport $r) => self::present($r))->values()]);
    }

    public function blocks(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->safety->blocks($ctx->user, $ctx->actor)->map(fn (ActorBlock $b) => [
            'actor_id' => $b->blocked_actor_id, 'name' => RentalPresenter::providerName($b->blocked_actor_id), 'created_at' => $b->created_at->utc()->toIso8601ZuluString(),
        ])->values()]);
    }

    public function block(Request $request, string $actorId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $this->safety->block($ctx->user, $ctx->actor, $actorId);

        return response()->json(['actor_id' => $actorId, 'blocked' => true]);
    }

    /** Block the owner of a listing or profile, or the other side of a conversation (no account id needed). */
    public function blockTarget(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(self::targetRules());
        $b = $this->safety->blockTarget($ctx->user, $ctx->actor, $d['target_type'], $d['target_id'], $d['conversation_kind'] ?? null);

        return response()->json(['actor_id' => $b->blocked_actor_id, 'name' => RentalPresenter::providerName($b->blocked_actor_id), 'blocked' => true]);
    }

    public function unblock(Request $request, string $actorId): Response
    {
        $ctx = $this->ctx($request);
        $this->safety->unblock($ctx->user, $ctx->actor, $actorId);

        return response()->noContent();
    }
}
