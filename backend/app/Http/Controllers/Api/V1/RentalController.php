<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Rentals\Models\RentalBooking;
use App\Domain\Rentals\Models\RentalItem;
use App\Domain\Rentals\Models\RentalMessage;
use App\Domain\Rentals\Models\RentalUnitLog;
use App\Domain\Rentals\Services\RentalPresenter;
use App\Domain\Rentals\Services\RentalService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Equipment rental (IW-091). Browsing is public; everything else acts for the profile in X-Actor-Id.
 * Another profile's item, unit or booking looks missing (404).
 */
class RentalController extends Controller
{
    private const MONEY = ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'];

    private const TEXT = 'not_regex:/[<>]/';

    public function __construct(private readonly RentalService $rentals, private readonly RentalPresenter $present) {}

    private function ctx(Request $request): ActorContext
    {
        return $request->attributes->get(ActorContext::class);
    }

    private function l(): string
    {
        return app()->getLocale();
    }

    private function date(string $v): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', $v, 'Asia/Colombo') ?: throw new DomainException('rentals.invalid_dates', 422);
    }

    // ------------------------------------------------------------ public

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'category' => ['nullable', 'string', 'regex:/^[A-Z](\.[0-9]{2})?$/'], 'district' => ['nullable', Rule::in(array_keys(SriLankaGeo::DISTRICTS))],
            'q' => ['nullable', 'string', 'max:60'], 'start' => ['nullable', 'date_format:Y-m-d', 'required_with:end'], 'end' => ['nullable', 'date_format:Y-m-d', 'required_with:start'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = $this->rentals->search($f)->paginate(20);
        $dates = isset($f['start']) ? [$this->date($f['start']), $this->date($f['end'])] : null;

        return response()->json([
            'data' => collect($page->items())->map(fn (RentalItem $i) => $this->present->item($i, $this->l(), false,
                $dates === null ? null : $this->rentals->freeUnits($i, ...$dates)->count()))->values(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(string $itemId): JsonResponse
    {
        return response()->json($this->present->item($this->rentals->publicItem($itemId), $this->l()));
    }

    /** Price and availability before sending a request (FR-REN-02/04). */
    public function price(Request $request, string $itemId): JsonResponse
    {
        $d = $request->validate(['start' => ['required', 'date_format:Y-m-d'], 'end' => ['required', 'date_format:Y-m-d'], 'quantity' => ['required', 'integer', 'min:1', 'max:50']]);
        $item = $this->rentals->publicItem($itemId);
        [$s, $e] = [$this->date($d['start']), $this->date($d['end'])];

        return response()->json($this->rentals->price($item, $s, $e, (int) $d['quantity']) + ['available_units' => $this->rentals->freeUnits($item, $s, $e)->count()]);
    }

    // ------------------------------------------------------------ provider: items and units

    /** @return array<string, mixed> */
    private function itemRules(): array
    {
        return [
            'category' => ['required', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'title' => ['required', 'string', 'min:3', 'max:120', self::TEXT], 'description' => ['required', 'string', 'min:10', 'max:3000', self::TEXT],
            'source_locale' => ['nullable', Rule::in(['en', 'si', 'ta'])],
            'brand' => ['nullable', 'string', 'max:60', self::TEXT], 'model' => ['nullable', 'string', 'max:60', self::TEXT], 'specs' => ['nullable', 'string', 'max:1000', self::TEXT],
            'condition' => ['nullable', Rule::in(['new', 'good', 'fair'])], 'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'],
            'area' => ['nullable', 'string', 'max:60', self::TEXT], 'delivery' => ['nullable', 'boolean'], 'operator' => ['nullable', Rule::in(['none', 'optional', 'required'])],
            'rate_day' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'rate_week' => self::MONEY, 'rate_month' => self::MONEY, 'rate_hour' => self::MONEY, 'deposit' => self::MONEY,
            'charges_note' => ['nullable', 'string', 'max:1000', self::TEXT], 'min_days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ];
    }

    public function myItems(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->rentals->myItems($ctx->user, $ctx->actor)->map(fn (RentalItem $i) => $this->present->item($i, $this->l(), true))->values()]);
    }

    public function myItem(Request $request, string $itemId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->item($this->rentals->myItem($ctx->user, $ctx->actor, $itemId), $this->l(), true));
    }

    public function storeItem(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->item($this->rentals->saveItem($ctx->user, $ctx->actor, null, $request->validate($this->itemRules())), $this->l(), true), 201);
    }

    public function updateItem(Request $request, string $itemId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->item($this->rentals->saveItem($ctx->user, $ctx->actor, $itemId, $request->validate($this->itemRules())), $this->l(), true));
    }

    public function publish(Request $request, string $itemId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $on = (bool) $request->validate(['published' => ['required', 'boolean']])['published'];

        return response()->json($this->present->item($this->rentals->publish($ctx->user, $ctx->actor, $itemId, $on), $this->l(), true));
    }

    public function addUnit(Request $request, string $itemId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._\/-]*$/'],
            'serial' => ['nullable', 'string', 'max:60', self::TEXT], 'condition_note' => ['nullable', 'string', 'max:500', self::TEXT]]);

        return response()->json($this->present->unit($this->rentals->addUnit($ctx->user, $ctx->actor, $itemId, $d)), 201);
    }

    public function updateUnit(Request $request, string $unitId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['status' => ['sometimes', Rule::in(['maintenance', 'retired', 'available'])],
            'serial' => ['sometimes', 'nullable', 'string', 'max:60', self::TEXT], 'condition_note' => ['sometimes', 'nullable', 'string', 'max:500', self::TEXT]]);

        return response()->json($this->present->unit($this->rentals->updateUnit($ctx->user, $ctx->actor, $unitId, $d)));
    }

    public function clearUnit(Request $request, string $unitId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500', self::TEXT]]);

        return response()->json($this->present->unit($this->rentals->clearUnit($ctx->user, $ctx->actor, $unitId, $d['note'])));
    }

    public function unitLog(Request $request, string $unitId): JsonResponse
    {
        $ctx = $this->ctx($request);
        if ($request->isMethod('post')) {
            $d = $request->validate(['kind' => ['required', Rule::in(['maintenance', 'repair'])], 'note' => ['required', 'string', 'min:3', 'max:500', self::TEXT]]);
            $this->rentals->logMaintenance($ctx->user, $ctx->actor, $unitId, $d['kind'], $d['note']);
        }

        return response()->json(['data' => $this->rentals->unitLogs($ctx->user, $ctx->actor, $unitId)
            ->map(fn (RentalUnitLog $l) => ['kind' => $l->kind, 'note' => $l->note, 'created_at' => $l->created_at->utc()->toIso8601ZuluString()])->values()],
            $request->isMethod('post') ? 201 : 200);
    }

    public function block(Request $request, string $unitId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['kind' => ['required', Rule::in(['manual', 'maintenance'])], 'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:300', self::TEXT]]);

        return response()->json($this->present->block($this->rentals->blockUnit($ctx->user, $ctx->actor, $unitId, $d['kind'],
            $this->date($d['start_date']), $this->date($d['end_date']), $d['note'] ?? null)), 201);
    }

    public function releaseBlock(Request $request, string $blockId): Response
    {
        $ctx = $this->ctx($request);
        $this->rentals->releaseBlock($ctx->user, $ctx->actor, $blockId);

        return response()->noContent();
    }

    // ------------------------------------------------------------ bookings

    private function booking(Request $request, RentalBooking $b): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->booking($this->rentals->booking($ctx->user, $ctx->actor, $b->id), $this->l(), $ctx->actor->id));
    }

    public function requestBooking(Request $request, string $itemId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d'], 'quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'delivery' => ['nullable', 'boolean'], 'with_operator' => ['nullable', 'boolean'],
            'site_district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'site_area' => ['nullable', 'string', 'max:60', self::TEXT],
            'purpose' => ['required', 'string', 'min:5', 'max:500', self::TEXT], 'site_access' => ['nullable', 'string', 'max:500', self::TEXT],
        ]);
        $b = $this->rentals->request($ctx->user, $ctx->actor, $itemId, $d);

        return $this->booking($request, $b)->setStatusCode(201);
    }

    public function bookings(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $side = $request->validate(['as' => ['nullable', Rule::in(['customer', 'provider'])]])['as'] ?? 'customer';

        return response()->json(['data' => $this->rentals->bookings($ctx->user, $ctx->actor, $side)
            ->map(fn (RentalBooking $b) => $this->present->booking($b, $this->l(), $ctx->actor->id))->values()]);
    }

    public function showBooking(Request $request, string $bookingId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->present->booking($this->rentals->booking($ctx->user, $ctx->actor, $bookingId), $this->l(), $ctx->actor->id));
    }

    public function act(Request $request, string $bookingId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);
        [$u, $a] = [$ctx->user, $ctx->actor];
        $reason = fn () => $request->validate(['reason' => ['nullable', 'string', 'max:300', self::TEXT]])['reason'] ?? null;
        $record = fn () => $request->validate(['condition_note' => ['required', 'string', 'min:3', 'max:1000', self::TEXT],
            'accessories' => ['nullable', 'string', 'max:500', self::TEXT], 'meter_reading' => ['nullable', 'string', 'max:30', self::TEXT],
            'fuel_level' => ['nullable', 'string', 'max:30', self::TEXT], 'deposit_received' => self::MONEY]);

        $b = match ($action) {
            'accept' => $this->rentals->accept($u, $a, $bookingId),
            'decline' => $this->rentals->decline($u, $a, $bookingId, $reason()),
            'propose' => (function () use ($request, $u, $a, $bookingId) {
                $d = $request->validate(['start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d']]);

                return $this->rentals->propose($u, $a, $bookingId, $this->date($d['start_date']), $this->date($d['end_date']));
            })(),
            'accept-proposal' => $this->rentals->acceptProposal($u, $a, $bookingId),
            'cancel' => $this->rentals->cancel($u, $a, $bookingId, $reason()),
            'handover' => tap(RentalBooking::query()->find($bookingId), fn () => $this->rentals->handover($u, $a, $bookingId, $record())),
            'acknowledge' => tap(RentalBooking::query()->find($bookingId), fn () => $this->rentals->acknowledge($u, $a, $bookingId,
                $request->validate(['note' => ['nullable', 'string', 'max:500', self::TEXT]])['note'] ?? null)),
            'extension' => $this->rentals->requestExtension($u, $a, $bookingId, $this->date($request->validate(['end_date' => ['required', 'date_format:Y-m-d']])['end_date'])),
            'extension-approve' => $this->rentals->decideExtension($u, $a, $bookingId, true),
            'extension-decline' => $this->rentals->decideExtension($u, $a, $bookingId, false),
            'return' => tap(RentalBooking::query()->find($bookingId), fn () => $this->rentals->returned($u, $a, $bookingId, $record())),
            'charges' => tap(RentalBooking::query()->find($bookingId), fn () => $this->rentals->addCharge($u, $a, $bookingId, $request->validate([
                'kind' => ['required', Rule::in(['late', 'damage', 'fuel', 'cleaning', 'delivery', 'other'])],
                'description' => ['required', 'string', 'min:3', 'max:300', self::TEXT],
                'amount' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/']]))),
            'complete' => $this->rentals->complete($u, $a, $bookingId, $request->validate(['deposit_returned' => self::MONEY])['deposit_returned'] ?? null),
            default => throw new DomainException('not_found', 404),
        };

        return $this->booking($request, $b ?? throw new DomainException('not_found', 404));
    }

    public function charge(Request $request, string $chargeId, string $action): JsonResponse
    {
        $ctx = $this->ctx($request);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500', self::TEXT]])['note'] ?? null;
        $c = match ($action) {
            'accept' => $this->rentals->answerCharge($ctx->user, $ctx->actor, $chargeId, true, $note),
            'dispute' => $this->rentals->answerCharge($ctx->user, $ctx->actor, $chargeId, false, $note),
            'withdraw' => $this->rentals->withdrawCharge($ctx->user, $ctx->actor, $chargeId),
            default => throw new DomainException('not_found', 404),
        };

        return response()->json($this->present->charge($c));
    }

    public function messages(Request $request, string $bookingId): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json(['data' => $this->rentals->messages($ctx->user, $ctx->actor, $bookingId)->map(fn (RentalMessage $m) => $this->present->message($m, $ctx->actor->id))->values()]);
    }

    public function send(Request $request, string $bookingId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000', self::TEXT]]);

        return response()->json($this->present->message($this->rentals->send($ctx->user, $ctx->actor, $bookingId, $d['body']), $ctx->actor->id), 201);
    }
}
