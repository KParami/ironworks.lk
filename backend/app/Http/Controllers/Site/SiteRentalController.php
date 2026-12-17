<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Rentals\Models\RentalBooking;
use App\Domain\Rentals\Models\RentalItem;
use App\Domain\Rentals\Models\RentalMessage;
use App\Domain\Rentals\Services\RentalPresenter;
use App\Domain\Rentals\Services\RentalService;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use App\Support\GuestPreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Equipment rental on the website (IW-091w) for customers without the app: browse, check the price, send a booking
 * request, and follow the booking (cancel, accept new dates, confirm the handover, ask for more days, answer charges,
 * private messages). Same rules as the app (RentalService); acts for the personal profile. Pages exist only while the
 * rentals module is on for customers.
 */
class SiteRentalController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    public function __construct(private readonly RentalService $rentals, private readonly RentalPresenter $present) {}

    private function on(): void
    {
        // Resolved per request: published settings can change between requests.
        abort_unless(app(FeatureGate::class)->enabled('rentals', 'customer'), 404);
    }

    /** @return array{0: ?User, 1: ?Actor} */
    private function me(Request $request): array
    {
        /** @var ?AuthSession $s */
        $s = $request->attributes->get(AuthSession::class);

        return [$s?->user, $s?->user?->personalActor];
    }

    private function date(?string $v): ?Carbon
    {
        if ($v === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }

        return Carbon::createFromFormat('!Y-m-d', $v, 'Asia/Colombo') ?: null;
    }

    public function index(Request $request, CategoryService $categories): View
    {
        $this->on();
        $f = $request->validate([
            'category' => ['nullable', 'string', 'regex:/^[A-Z](\.[0-9]{2})?$/'], 'district' => ['nullable', Rule::in(array_keys(SriLankaGeo::DISTRICTS))],
            'q' => ['nullable', 'string', 'max:60'], 'start' => ['nullable', 'date_format:Y-m-d'], 'end' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $page = $this->rentals->search($f)->paginate(20)->withQueryString();
        [$s, $e] = [$this->date($f['start'] ?? null), $this->date($f['end'] ?? null)];
        $dates = $s !== null && $e !== null && $s->lte($e) ? [$s, $e] : null;

        [$items, $preview] = GuestPreview::cut($request, collect($page->items())->map(fn (RentalItem $i) => $this->present->item($i, App::getLocale(), false,
            $dates === null ? null : $this->rentals->freeUnits($i, ...$dates)->count()))->all(), $page);

        return view('site.rentals.index', [
            'items' => $items, 'preview' => $preview,
            'page' => $page, 'filters' => $f, 'families' => $categories->tree(App::getLocale(), 'rental'), 'districts' => SriLankaGeo::DISTRICTS,
        ]);
    }

    public function show(Request $request, string $itemId): View
    {
        $this->on();
        try {
            $item = $this->rentals->publicItem($itemId);
        } catch (DomainException) {
            abort(404);
        }
        $q = $request->validate(['start' => ['nullable', 'date_format:Y-m-d'], 'end' => ['nullable', 'date_format:Y-m-d'], 'quantity' => ['nullable', 'integer', 'min:1', 'max:50']]);
        [$s, $e] = [$this->date($q['start'] ?? null), $this->date($q['end'] ?? null)];
        $price = null;
        $priceError = null;
        if ($s !== null && $e !== null) {
            try {
                $price = $this->rentals->price($item, $s, $e, (int) ($q['quantity'] ?? 1)) + ['available_units' => $this->rentals->freeUnits($item, $s, $e)->count()];
            } catch (DomainException $ex) {
                $priceError = __('errors.'.$ex->errorCode);
            }
        }
        [$user] = $this->me($request);

        return view('site.rentals.show', ['i' => $this->present->item($item, App::getLocale()), 'q' => $q, 'price' => $price, 'priceError' => $priceError,
            'signedIn' => $user !== null, 'districts' => SriLankaGeo::DISTRICTS, 'today' => today('Asia/Colombo')->toDateString()]);
    }

    public function book(Request $request, string $itemId): RedirectResponse
    {
        $this->on();
        [$user, $actor] = $this->me($request);
        abort_if($actor === null, 404);
        $d = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d'], 'quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'delivery' => ['nullable', 'boolean'], 'with_operator' => ['nullable', 'boolean'],
            'site_district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'site_area' => ['nullable', 'string', 'max:60', self::TEXT],
            'purpose' => ['required', 'string', 'min:5', 'max:500', self::TEXT], 'site_access' => ['nullable', 'string', 'max:500', self::TEXT],
        ]);
        try {
            $b = $this->rentals->request($user, $actor, $itemId, $d);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('site.rentals.booking', $b->id)->with('status', __('site.rental_requested'));
    }

    public function mine(Request $request): View
    {
        [$user, $actor] = $this->me($request);
        abort_if($actor === null, 404);

        return view('site.rentals.mine', ['items' => $this->rentals->bookings($user, $actor, 'customer')
            ->map(fn (RentalBooking $b) => $this->present->booking($b, App::getLocale(), $actor->id))->all()]);
    }

    public function booking(Request $request, string $bookingId): View
    {
        [$user, $actor] = $this->me($request);
        abort_if($actor === null, 404);
        try {
            $b = $this->rentals->booking($user, $actor, $bookingId);
        } catch (DomainException) {
            abort(404);
        }
        abort_unless($b->customer_actor_id === $actor->id, 404);

        return view('site.rentals.booking', ['b' => $this->present->booking($b, App::getLocale(), $actor->id),
            'messages' => $this->rentals->messages($user, $actor, $bookingId)->map(fn (RentalMessage $m) => $this->present->message($m, $actor->id))->all()]);
    }

    /** Customer actions only; provider actions stay in the app for now. */
    public function act(Request $request, string $bookingId, string $action): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        abort_if($actor === null, 404);
        try {
            match ($action) {
                'cancel' => $this->rentals->cancel($user, $actor, $this->own($actor, $bookingId), $request->validate(['reason' => ['nullable', 'string', 'max:300', self::TEXT]])['reason'] ?? null),
                'accept-proposal' => $this->rentals->acceptProposal($user, $actor, $bookingId),
                'acknowledge' => $this->rentals->acknowledge($user, $actor, $bookingId, $request->validate(['note' => ['nullable', 'string', 'max:500', self::TEXT]])['note'] ?? null),
                'extension' => $this->rentals->requestExtension($user, $actor, $bookingId,
                    $this->date($request->validate(['end_date' => ['required', 'date_format:Y-m-d']])['end_date']) ?? throw new DomainException('rentals.invalid_dates', 422)),
                'message' => $this->rentals->send($user, $actor, $this->own($actor, $bookingId), $request->validate(['body' => ['required', 'string', 'max:2000', self::TEXT]])['body']),
                default => abort(404),
            };
        } catch (DomainException $e) {
            return back()->withErrors(['form' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('site.rentals.booking', $bookingId)->with('status', __('site.saved'));
    }

    public function charge(Request $request, string $chargeId, string $action): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        abort_if($actor === null, 404);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500', self::TEXT]])['note'] ?? null;
        try {
            $c = $this->rentals->answerCharge($user, $actor, $chargeId, $action === 'accept', $note);
        } catch (DomainException $e) {
            return back()->withErrors(['form' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('site.rentals.booking', $c->booking_id)->with('status', __('site.saved'));
    }

    /** Website actions act only on bookings this person made as a customer. */
    private function own(Actor $actor, string $bookingId): string
    {
        return RentalBooking::query()->whereKey($bookingId)->where('customer_actor_id', $actor->id)->exists() ? $bookingId : throw new DomainException('not_found', 404);
    }
}
