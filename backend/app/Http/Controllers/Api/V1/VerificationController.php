<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Verification\Models\VerificationDocument;
use App\Domain\Verification\Services\VerificationService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Verification cases of the profile in X-Actor-Id (FR-ID-05/06). Thin: rules live in VerificationService. */
class VerificationController extends Controller
{
    public function __construct(private readonly VerificationService $verification) {}

    public function index(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->verification->list($ctx->user, $ctx->actor)->map->toApi()->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate(['role' => ['required', 'string', 'max:40']]);
        $case = $this->verification->open($ctx->user, $ctx->actor, $data['role']);

        return response()->json($case->toApi(), $case->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, string $caseId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->verification->find($ctx->user, $ctx->actor, $caseId)->toApi());
    }

    public function addDocument(Request $request, string $caseId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate([
            'file_id' => ['required', 'uuid'],
            'kind' => ['required', Rule::in(VerificationDocument::KINDS)],
        ]);

        return response()->json($this->verification->addDocument($ctx->user, $ctx->actor, $caseId, $data['file_id'], $data['kind'])->toApi(), 201);
    }

    public function removeDocument(Request $request, string $caseId, string $documentId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->verification->removeDocument($ctx->user, $ctx->actor, $caseId, $documentId)->toApi());
    }

    public function submit(Request $request, string $caseId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        return response()->json($this->verification->submit($ctx->user, $ctx->actor, $caseId, $data['note'] ?? null)->toApi());
    }

    private function ctx(Request $request): ActorContext
    {
        return $request->attributes->get(ActorContext::class);
    }
}
