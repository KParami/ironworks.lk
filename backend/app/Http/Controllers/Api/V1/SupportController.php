<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Support\Models\SupportTicket;
use App\Domain\Support\Services\SupportService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The signed-in person's support tickets (FR-COM-08, BOP-03). Only their own; never internal notes. */
class SupportController extends Controller
{
    public function __construct(private readonly SupportService $support) {}

    public function index(Request $request): JsonResponse
    {
        $list = SupportTicket::query()->where('user_id', $request->user()->id)->latest('last_activity_at')->limit(50)->get();

        return response()->json(['data' => $list->map(fn (SupportTicket $t) => $t->toApi())->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(SupportTicket::TYPES)],
            'mode' => ['sometimes', Rule::in(['customer', 'provider'])],
            'subject' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['required', 'string', 'min:5', 'max:5000'],
            'related_reference' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            'attachment_file_ids' => ['sometimes', 'array', 'max:'.SupportService::MAX_ATTACHMENTS],
            'attachment_file_ids.*' => ['uuid'],
        ]);
        $ticket = $this->support->open($request->user(), $data['mode'] ?? 'customer', $data['type'], $data['subject'], $data['body'], $data['related_reference'] ?? null, $data['attachment_file_ids'] ?? []);

        return response()->json($ticket->toApi(true), 201);
    }

    public function show(Request $request, string $ticketId): JsonResponse
    {
        return response()->json($this->support->findForUser($request->user(), $ticketId)->toApi(true));
    }

    public function reply(Request $request, string $ticketId): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:5000'],
            'attachment_file_ids' => ['sometimes', 'array', 'max:'.SupportService::MAX_ATTACHMENTS],
            'attachment_file_ids.*' => ['uuid'],
        ]);

        return response()->json($this->support->userReply($request->user(), $ticketId, $data['body'], $data['attachment_file_ids'] ?? [])->toApi(true));
    }

    public function rate(Request $request, string $ticketId): JsonResponse
    {
        $data = $request->validate(['score' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000']]);

        return response()->json($this->support->rate($request->user(), $ticketId, (int) $data['score'], $data['comment'] ?? null)->toApi(true));
    }
}
