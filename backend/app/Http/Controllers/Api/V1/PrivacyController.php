<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Privacy\Models\PrivacyRequest;
use App\Domain\Privacy\Services\ConsentService;
use App\Domain\Privacy\Services\PrivacyRequestService;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Privacy centre for the signed-in person (PRIV-01/03, MOB-C03/C04). Only ever their own records. */
class PrivacyController extends Controller
{
    public function consents(Request $request, ConsentService $consents): JsonResponse
    {
        return response()->json(['data' => $consents->current($request->user())]);
    }

    public function setConsent(Request $request, string $purpose, ConsentService $consents): JsonResponse
    {
        $data = $request->validate(['granted' => ['required', 'boolean'], 'source' => ['sometimes', Rule::in(['app', 'web'])]]);

        return response()->json($consents->set($request->user(), $purpose, (bool) $data['granted'], $data['source'] ?? 'app', app()->getLocale()));
    }

    public function index(Request $request): JsonResponse
    {
        $list = PrivacyRequest::query()->where('user_id', $request->user()->id)->latest()->limit(50)->get();

        return response()->json(['data' => $list->map->toApi()->values()]);
    }

    public function store(Request $request, PrivacyRequestService $requests): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(PrivacyRequest::TYPES)],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);
        /** @var AuthSession $session */
        $session = $request->attributes->get(TokenService::REQUEST_SESSION);

        return response()->json($requests->submit($request->user(), $session, $data['type'], $data['details'] ?? null)->toApi(), 201);
    }

    public function show(Request $request, string $requestId): JsonResponse
    {
        // Someone else's request looks exactly like a missing one (no ID probing).
        $req = PrivacyRequest::query()->where('user_id', $request->user()->id)->find($requestId) ?? throw new DomainException('not_found', 404);

        return response()->json($req->toApi());
    }
}
