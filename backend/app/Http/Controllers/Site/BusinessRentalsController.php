<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Domain\Rentals\Models\RentalBlock;
use App\Domain\Rentals\Models\RentalBooking;
use App\Domain\Rentals\Models\RentalCharge;
use App\Domain\Rentals\Models\RentalItem;
use App\Domain\Rentals\Models\RentalUnit;
use App\Domain\Rentals\Services\RentalPresenter;
use App\Domain\Rentals\Services\RentalService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * My business → Machine hire on the website (IW-051d, SUR-04): items with their numbered units, unit status, blocked
 * dates and maintenance notes; booking requests (accept, decline, propose other dates), handover and return records,
 * extensions, extra charges, completion with the deposit returned, and private messages. Behind the `portal`
 * middleware; every action goes through RentalService as that person for that profile (same rules as the app,
 * including the double-booking protection in the database). Customers are shown only as "Customer".
 */
class BusinessRentalsController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    private const MONEY = ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'];

    public function __construct(private readonly RentalService $rentals, private readonly RentalPresenter $present) {}

    private function ctx(Request $request): ActorContext
    {
        $ctx = $request->attributes->get(ActorContext::class);
        abort_unless($ctx->actor->roles->contains(fn ($r) => $r->role === Role::ToolRentalProvider
            && in_array($r->status, ['active', 'pending_verification'], true)), 404);

        return $ctx;
    }

    private function moduleOn(): void
    {
        abort_unless(app(FeatureGate::class)->enabled('rentals', 'provider'), 404);
    }

    private function date(string $v): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', $v, 'Asia/Colombo') ?: throw new DomainException('rentals.invalid_dates', 422);
    }

    // ------------------------------------------------------------ items and units

    public function items(Request $request): View
    {
        $ctx = $this->ctx($request);

        return view('site.business.rt.items', ['items' => $this->rentals->myItems($ctx->user, $ctx->actor)
            ->map(fn (RentalItem $i) => $this->present->item($i, App::getLocale(), true))->all()]);
    }

    public function newItem(Request $request, CategoryService $categories): View
    {
        $this->ctx($request);
        $this->moduleOn();

        return view('site.business.rt.item', ['i' => null, 'families' => $categories->tree(App::getLocale(), 'rentals'), 'districts' => SriLankaGeo::DISTRICTS]);
    }

    public function item(Request $request, CategoryService $categories, string $itemId): View
    {
        $ctx = $this->ctx($request);
        try {
            $i = $this->rentals->myItem($ctx->user, $ctx->actor, $itemId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.business.rt.item', ['i' => $this->present->item($i, App::getLocale(), true), 'families' => $categories->tree(App::getLocale(), 'rentals'),
            'districts' => SriLankaGeo::DISTRICTS]);
    }

    public function saveItem(Request $request, ?string $itemId = null): RedirectResponse
    {
        $ctx = $this->ctx($request);
        if ($itemId === null) {
            $this->moduleOn();
        }
        $d = $request->validate([
            'category' => ['required', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'title' => ['required', 'string', 'min:3', 'max:120', self::TEXT], 'description' => ['required', 'string', 'min:10', 'max:3000', self::TEXT],
            'brand' => ['nullable', 'string', 'max:60', self::TEXT], 'model' => ['nullable', 'string', 'max:60', self::TEXT], 'specs' => ['nullable', 'string', 'max:1000', self::TEXT],
            'condition' => ['nullable', Rule::in(['new', 'good', 'fair'])], 'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'],
            'area' => ['nullable', 'string', 'max:60', self::TEXT], 'delivery' => ['nullable', 'boolean'], 'operator' => ['nullable', Rule::in(['none', 'optional', 'required'])],
            'rate_day' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'rate_week' => self::MONEY, 'rate_month' => self::MONEY, 'rate_hour' => self::MONEY, 'deposit' => self::MONEY,
            'charges_note' => ['nullable', 'string', 'max:1000', self::TEXT], 'min_days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);
        $d = array_map(fn ($v) => $v === '' ? null : $v, $d);
        $d['delivery'] = (bool) ($d['delivery'] ?? false);
        try {
            $i = $this->rentals->saveItem($ctx->user, $ctx->actor, $itemId, $d);
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.biz.rt.item', $i->id)->with('status', __('site.bz_saved'));
    }

    public function publish(Request $request, string $itemId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();
        $on = (bool) $request->validate(['published' => ['required', 'boolean']])['published'];

        return $this->attempt(fn () => $this->rentals->publish($ctx->user, $ctx->actor, $itemId, $on), __('site.bz_saved'));
    }

    public function addUnit(Request $request, string $itemId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $d = $request->validate(['code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._\/-]*$/'],
            'serial' => ['nullable', 'string', 'max:60', self::TEXT], 'condition_note' => ['nullable', 'string', 'max:500', self::TEXT]]);

        return $this->attempt(fn () => $this->rentals->addUnit($ctx->user, $ctx->actor, $itemId, $d), __('site.bz_saved'));
    }

    public function unitStatus(Request $request, string $unitId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->ownUnit($ctx, $unitId);
        $d = $request->validate(['status' => ['required', Rule::in(['maintenance', 'retired', 'available'])]]);

        return $this->attempt(fn () => $this->rentals->updateUnit($ctx->user, $ctx->actor, $unitId, $d), __('site.bz_saved'));
    }

    public function clearUnit(Request $request, string $unitId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->ownUnit($ctx, $unitId);
        $d = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500', self::TEXT]]);

        return $this->attempt(fn () => $this->rentals->clearUnit($ctx->user, $ctx->actor, $unitId, $d['note']), __('site.bz_saved'));
    }

    public function logUnit(Request $request, string $unitId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->ownUnit($ctx, $unitId);
        $d = $request->validate(['kind' => ['required', Rule::in(['maintenance', 'repair'])], 'note' => ['required', 'string', 'min:3', 'max:500', self::TEXT]]);

        return $this->attempt(fn () => $this->rentals->logMaintenance($ctx->user, $ctx->actor, $unitId, $d['kind'], $d['note']), __('site.bz_saved'));
    }

    public function unitLog(Request $request, string $unitId): View
    {
        $ctx = $this->ctx($request);
        $u = $this->ownUnit($ctx, $unitId);
        try {
            $logs = $this->rentals->unitLogs($ctx->user, $ctx->actor, $unitId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.business.rt.unit', ['u' => $this->present->unit($u), 'itemId' => $u->item_id,
            'logs' => $logs->map(fn ($l) => ['kind' => $l->kind, 'note' => $l->note, 'at' => $l->created_at->utc()->toIso8601ZuluString()])->all()]);
    }

    public function block(Request $request, string $unitId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $this->ownUnit($ctx, $unitId);
        $d = $request->validate(['kind' => ['required', Rule::in(['manual', 'maintenance'])], 'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:300', self::TEXT]]);

        return $this->attempt(fn () => $this->rentals->blockUnit($ctx->user, $ctx->actor, $unitId, $d['kind'], $this->date($d['start_date']),
            $this->date($d['end_date']), $d['note'] ?? null), __('site.rt_blocked'));
    }

    public function releaseBlock(Request $request, string $blockId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        abort_unless(RentalBlock::query()->whereKey($blockId)->whereHas('unit.item', fn ($q) => $q->where('actor_id', $ctx->actor->id))->exists(), 404);

        return $this->attempt(fn () => $this->rentals->releaseBlock($ctx->user, $ctx->actor, $blockId), __('site.bz_saved'));
    }

    private function ownUnit(ActorContext $ctx, string $unitId): RentalUnit
    {
        $u = RentalUnit::query()->whereKey($unitId)->whereHas('item', fn ($q) => $q->where('actor_id', $ctx->actor->id))->first();
        abort_if($u === null, 404);

        return $u;
    }

    // ------------------------------------------------------------ bookings

    public function bookings(Request $request): View
    {
        $ctx = $this->ctx($request);

        return view('site.business.rt.bookings', ['bookings' => $this->rentals->bookings($ctx->user, $ctx->actor, 'provider')
            ->map(fn (RentalBooking $b) => $this->present->booking($b, App::getLocale(), $ctx->actor->id))->all()]);
    }

    public function booking(Request $request, string $bookingId): View
    {
        $ctx = $this->ctx($request);
        try {
            $b = $this->rentals->booking($ctx->user, $ctx->actor, $bookingId);
            abort_unless($b->provider_actor_id === $ctx->actor->id, 404);
            $messages = $this->rentals->messages($ctx->user, $ctx->actor, $bookingId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.business.rt.booking', ['b' => $this->present->booking($b, App::getLocale(), $ctx->actor->id),
            'messages' => $messages->map(fn ($m) => $this->present->message($m, $ctx->actor->id))->all()]);
    }

    public function act(Request $request, string $bookingId, string $action): RedirectResponse
    {
        $ctx = $this->ctx($request);
        [$u, $a] = [$ctx->user, $ctx->actor];
        abort_unless(RentalBooking::query()->whereKey($bookingId)->where('provider_actor_id', $a->id)->exists(), 404);
        $record = fn () => $request->validate(['condition_note' => ['required', 'string', 'min:3', 'max:1000', self::TEXT],
            'accessories' => ['nullable', 'string', 'max:500', self::TEXT], 'meter_reading' => ['nullable', 'string', 'max:30', self::TEXT],
            'fuel_level' => ['nullable', 'string', 'max:30', self::TEXT], 'deposit_received' => self::MONEY]);
        $data = match ($action) {
            'decline' => $request->validate(['reason' => ['nullable', 'string', 'max:300', self::TEXT]]),
            'propose' => $request->validate(['start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d']]),
            'handover', 'return' => $record(),
            'charges' => $request->validate(['kind' => ['required', Rule::in(['late', 'damage', 'fuel', 'cleaning', 'delivery', 'other'])],
                'description' => ['required', 'string', 'min:3', 'max:300', self::TEXT],
                'amount' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/']]),
            'complete' => $request->validate(['deposit_returned' => self::MONEY]),
            default => [],
        };

        return $this->attempt(fn () => match ($action) {
            'accept' => $this->rentals->accept($u, $a, $bookingId),
            'decline' => $this->rentals->decline($u, $a, $bookingId, $data['reason'] ?? null),
            'propose' => $this->rentals->propose($u, $a, $bookingId, $this->date($data['start_date']), $this->date($data['end_date'])),
            'handover' => $this->rentals->handover($u, $a, $bookingId, $data),
            'return' => $this->rentals->returned($u, $a, $bookingId, $data),
            'extension-approve' => $this->rentals->decideExtension($u, $a, $bookingId, true),
            'extension-decline' => $this->rentals->decideExtension($u, $a, $bookingId, false),
            'charges' => $this->rentals->addCharge($u, $a, $bookingId, $data),
            'complete' => $this->rentals->complete($u, $a, $bookingId, ($data['deposit_returned'] ?? '') === '' ? null : $data['deposit_returned']),
            default => abort(404),
        }, __('site.hw_done'));
    }

    public function withdrawCharge(Request $request, string $chargeId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        abort_unless(RentalCharge::query()->whereKey($chargeId)->whereIn('booking_id', RentalBooking::query()->where('provider_actor_id', $ctx->actor->id)->select('id'))->exists(), 404);

        return $this->attempt(fn () => $this->rentals->withdrawCharge($ctx->user, $ctx->actor, $chargeId), __('site.hw_done'));
    }

    public function message(Request $request, string $bookingId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        abort_unless(app(FeatureGate::class)->enabled('messaging', 'provider'), 404);
        abort_unless(RentalBooking::query()->whereKey($bookingId)->where('provider_actor_id', $ctx->actor->id)->exists(), 404);
        $d = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000', self::TEXT]]);

        return $this->attempt(fn () => $this->rentals->send($ctx->user, $ctx->actor, $bookingId, $d['body']), null);
    }

    // ------------------------------------------------------------ helpers

    private function attempt(callable $fn, ?string $ok): RedirectResponse
    {
        try {
            $fn();
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return $ok === null ? back() : back()->with('status', $ok);
    }

    private function fail(DomainException $e): RedirectResponse
    {
        if ($e->status === 404) {
            abort(404);
        }

        return back()->withInput()->withErrors(['form' => __('errors.'.$e->errorCode)]);
    }
}
