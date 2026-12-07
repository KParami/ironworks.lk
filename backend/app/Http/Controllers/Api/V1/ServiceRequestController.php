<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Jobs\Models\Quote;
use App\Domain\Jobs\Models\QuoteMessage;
use App\Domain\Jobs\Models\ServiceRequest;
use App\Domain\Jobs\Services\RequestPresenter;
use App\Domain\Jobs\Services\RequestService;
use App\Domain\Reviews\Models\Review;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Service requests, quotes and messages (IW-032/037/040). Everything acts for the profile in X-Actor-Id; another
 * profile's request, quote or conversation looks missing (404).
 */
class ServiceRequestController extends Controller
{
    public function __construct(private readonly RequestService $requests, private readonly RequestPresenter $present) {}

    private function ctx(Request $request): ActorContext
    {
        return $request->attributes->get(ActorContext::class);
    }

    private function locale(): string
    {
        return app()->getLocale();
    }

    // ------------------------------------------------------------ customer

    public function store(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate([
            'category' => ['required', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'title' => ['required', 'string', 'min:5', 'max:120', 'not_regex:/[<>]/'],
            'description' => ['required', 'string', 'min:20', 'max:3000', 'not_regex:/[<>]/'],
            'source_locale' => ['nullable', Rule::in(['en', 'si', 'ta'])],
            'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'],
            'area' => ['nullable', 'string', 'max:60', 'not_regex:/[<>]/'],
            'scope' => ['nullable', Rule::in(['labour', 'material', 'both'])],
            'timing' => ['nullable', Rule::in(['urgent', 'this_week', 'this_month', 'flexible'])],
            'budget_min' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'budget_max' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
        ]);

        return response()->json($this->present->request($this->requests->create($ctx->user, $ctx->actor, $data), $this->locale()), 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->requests->mine($ctx->user, $ctx->actor)
            ->map(fn (ServiceRequest $r) => $this->present->request($r, $this->locale()) + ['quote_count' => (int) $r->quote_count])->values()]);
    }

    public function show(Request $request, string $requestId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $r = $this->requests->ownRequest($ctx->user, $ctx->actor, $requestId);

        return response()->json($this->present->request($r, $this->locale()) + [
            'quotes' => $r->quotes->map(fn (Quote $q) => $this->present->quote($q, $ctx->actor->id))->values(),
            'review' => Review::query()->where('request_id', $r->id)->first()?->toPublic(),
        ]);
    }

    public function cancel(Request $request, string $requestId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $r = $this->requests->cancel($ctx->user, $ctx->actor, $requestId);

        return response()->json($this->present->request($r->load('category'), $this->locale()));
    }

    public function accept(Request $request, string $quoteId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->quote($this->requests->accept($ctx->user, $ctx->actor, $quoteId), $ctx->actor->id));
    }

    // ------------------------------------------------------------ provider

    public function feed(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $page = $this->requests->feed($ctx->user, $ctx->actor)->paginate(20);
        $mine = Quote::query()->where('provider_actor_id', $ctx->actor->id)->whereIn('request_id', collect($page->items())->pluck('id'))->pluck('status', 'request_id');

        return response()->json([
            'data' => collect($page->items())->map(fn (ServiceRequest $r) => $this->present->request($r, $this->locale()) + ['my_quote_status' => $mine[$r->id] ?? null])->values(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function providerView(Request $request, string $requestId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $r = $this->requests->forProvider($ctx->user, $ctx->actor, $requestId);
        $q = Quote::query()->where('request_id', $r->id)->where('provider_actor_id', $ctx->actor->id)->first();

        return response()->json($this->present->request($r, $this->locale()) + ['my_quote' => $q === null ? null : $this->present->quote($q, $ctx->actor->id)]);
    }

    public function submitQuote(Request $request, string $requestId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'price_basis' => ['required', Rule::in(Quote::BASES)],
            'unit' => ['nullable', 'string', 'max:30', 'not_regex:/[<>]/'],
            'includes' => ['nullable', Rule::in(['labour', 'material', 'both'])],
            'message' => ['required', 'string', 'min:10', 'max:2000', 'not_regex:/[<>]/'],
            'start_in_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:730'],
            'valid_days' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);
        if ((float) $data['amount'] <= 0) {
            return response()->json(['error' => ['code' => 'validation.failed', 'message' => __('validation.gt.numeric', ['attribute' => 'amount', 'value' => 0])]], 422);
        }

        return response()->json($this->present->quote($this->requests->submitQuote($ctx->user, $ctx->actor, $requestId, $data), $ctx->actor->id));
    }

    public function withdraw(Request $request, string $quoteId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->quote($this->requests->withdraw($ctx->user, $ctx->actor, $quoteId), $ctx->actor->id));
    }

    public function myQuotes(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->requests->myQuotes($ctx->user, $ctx->actor)->map(fn (Quote $q) => $this->present->quote($q, $ctx->actor->id) + [
            'request' => ['number' => $q->request->number, 'title' => $q->request->title, 'category_title' => $q->request->category->label($this->locale()), 'status' => $q->request->status],
        ])->values()]);
    }

    // ------------------------------------------------------------ messages

    public function messages(Request $request, string $quoteId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->requests->messages($ctx->user, $ctx->actor, $quoteId)
            ->map(fn (QuoteMessage $m) => $this->present->message($m, $ctx->actor->id))->values()]);
    }

    public function send(Request $request, string $quoteId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        return response()->json($this->present->message($this->requests->send($ctx->user, $ctx->actor, $quoteId, $data['body']), $ctx->actor->id), 201);
    }
}
