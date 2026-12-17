<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Content\Services\LegalService;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Property\Models\PropertyInquiry;
use App\Domain\Property\Models\PropertyLease;
use App\Domain\Property\Models\PropertyLeaseOffer;
use App\Domain\Property\Models\PropertyListing;
use App\Domain\Property\Models\PropertyMessage;
use App\Domain\Property\Services\LeaseService;
use App\Domain\Property\Services\PropertyPresenter;
use App\Domain\Property\Services\PropertyService;
use App\Domain\Property\Services\SavedSearchService;
use App\Http\Controllers\Api\V1\PropertyController;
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
 * Industrial property on the website (IW-081w), seeker side: public search and listing pages (approximate location
 * only), then — signed in — inquiries, viewings and messages. Owner tools stay in the app. Same rules as the API.
 */
class SitePropertyController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    public function __construct(private readonly PropertyService $property, private readonly PropertyPresenter $present, private readonly LeaseService $leases) {}

    private function leaseOn(): bool
    {
        return app(FeatureGate::class)->enabled('lease', 'customer');
    }

    private function on(): void
    {
        abort_unless(app(FeatureGate::class)->enabled('property', 'customer'), 404);
    }

    /** @return array{0: User, 1: Actor} */
    private function me(Request $request): array
    {
        /** @var ?AuthSession $s */
        $s = $request->attributes->get(AuthSession::class);
        $actor = $s?->user?->personalActor;
        abort_if($actor === null, 404);

        return [$s->user, $actor];
    }

    private function fail(DomainException $e): RedirectResponse
    {
        return back()->withInput()->withErrors(['form' => __('errors.'.$e->errorCode)]);
    }

    public function index(Request $request, CategoryService $categories): View
    {
        $this->on();
        $f = $request->validate([
            'district' => ['nullable', Rule::in(array_keys(SriLankaGeo::DISTRICTS))], 'category' => ['nullable', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'purpose' => ['nullable', Rule::in(['rent', 'lease'])], 'min_area' => ['nullable', 'numeric', 'min:0'], 'max_rent' => ['nullable', 'numeric', 'min:0'],
            'period' => ['nullable', Rule::in(['day', 'month', 'year'])], 'three_phase' => ['nullable', 'boolean'], 'truck_access' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:80'], 'sort' => ['nullable', Rule::in(['newest', 'area', 'price'])], 'page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $page = $this->property->search($f)->withQueryString();

        [$items, $preview] = GuestPreview::cut($request, collect($page->items())->map(fn (PropertyListing $l) => $this->present->listing($l))->all(), $page);

        return view('site.property.index', [
            'filters' => $f, 'saveable' => SavedSearchService::clean($f), 'preview' => $preview,
            'signedIn' => $request->attributes->get(AuthSession::class)?->user !== null, 'page' => $page, 'items' => $items,
            'families' => $categories->tree(App::getLocale(), 'property'), 'districts' => SriLankaGeo::DISTRICTS,
        ]);
    }

    /** Compare up to four listings side by side (WH-04). */
    public function compare(Request $request): View|RedirectResponse
    {
        $this->on();
        $d = $request->validate(['ids' => ['nullable', 'array', 'max:4'], 'ids.*' => ['uuid']]);
        $items = array_map(fn (PropertyListing $l) => $this->present->listing($l), $this->property->compare($d['ids'] ?? []));
        if (count($items) < 2) {
            return redirect()->route('site.property.index')->withErrors(['compare' => __('site.pr_compare_pick')]);
        }

        return view('site.property.compare', ['items' => $items]);
    }

    public function savedSearches(Request $request, SavedSearchService $saved): View
    {
        [$user, $actor] = $this->me($request);

        return view('site.property.saved', ['items' => $saved->mine($user, $actor)->all()]);
    }

    public function saveSearch(Request $request, SavedSearchService $saved): RedirectResponse
    {
        $this->on();
        [$user, $actor] = $this->me($request);
        $d = $request->validate(['name' => ['required', 'string', 'min:2', 'max:60', 'not_regex:/[<>]/'], 'filters' => ['required', 'array']]);
        $filters = validator($d['filters'], PropertyController::searchRules())->validate();
        unset($filters['sort']);
        try {
            $saved->create($user, $actor, $d['name'], $filters, $request->boolean('alerts'));
        } catch (DomainException $e) {
            return back()->withErrors(['saved' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('site.property.saved')->with('status', __('site.saved'));
    }

    public function searchAct(Request $request, string $searchId, string $action, SavedSearchService $saved): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        try {
            if ($action === 'delete') {
                $saved->delete($user, $actor, $searchId);
            } else {
                $saved->update($user, $actor, $searchId, ['alerts' => $action === 'alerts-on']);
            }
        } catch (DomainException) {
            abort(404);
        }

        return redirect()->route('site.property.saved')->with('status', __('site.saved'));
    }

    public function show(Request $request, string $listingId): View
    {
        $this->on();
        try {
            $l = $this->property->publicListing($listingId);
        } catch (DomainException) {
            abort(404);
        }
        $signedIn = $request->attributes->get(AuthSession::class)?->user !== null;

        return view('site.property.show', ['l' => $this->present->listing($l), 'signedIn' => $signedIn, 'today' => today('Asia/Colombo')->toDateString()]);
    }

    public function inquire(Request $request, string $listingId): RedirectResponse
    {
        $this->on();
        [$user, $actor] = $this->me($request);
        $d = $request->validate([
            'purpose' => ['required', Rule::in(['rent', 'lease'])], 'area_needed' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'move_in' => ['nullable', 'date_format:Y-m-d'], 'duration_months' => ['nullable', 'integer', 'min:1', 'max:600'],
            'budget' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,2})?$/'], 'intended_use' => ['required', 'string', 'min:3', 'max:300', self::TEXT],
            'message' => ['nullable', 'string', 'max:2000', self::TEXT],
        ]);
        try {
            $i = $this->property->createInquiry($user, $actor, $listingId, $d);
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.property.inquiry', $i->id)->with('status', __('site.pr_sent'));
    }

    public function mine(Request $request): View
    {
        [$user, $actor] = $this->me($request);

        return view('site.property.mine', ['items' => $this->property->myInquiries($user, $actor)->map(fn (PropertyInquiry $i) => $this->present->inquiry($i, 'seeker'))->all()]);
    }

    public function inquiry(Request $request, string $inquiryId): View
    {
        [$user, $actor] = $this->me($request);
        try {
            [$i, $side] = $this->property->inquiry($user, $actor, $inquiryId);
            $messages = $this->property->messages($user, $actor, $inquiryId);
        } catch (DomainException) {
            abort(404);
        }

        $leaseOn = $this->leaseOn() && $side === 'seeker';
        $terms = $leaseOn ? app(LegalService::class)->current('lease_terms') : null;

        return view('site.property.inquiry', [
            'i' => $this->present->inquiry($i, $side), 'side' => $side, 'leaseOn' => $leaseOn,
            'offers' => $leaseOn ? $this->leases->offers($user, $actor, $inquiryId)->map(fn (PropertyLeaseOffer $o) => $this->present->offer($o))->all() : [],
            'terms' => $terms === null ? null : ['version' => $terms->version, 'title' => $terms->text('title', App::getLocale()), 'body' => $terms->text('body', App::getLocale())],
            'messages' => $messages->map(fn (PropertyMessage $m) => $this->present->message($m, $actor->id))->all(),
            'minTime' => now('Asia/Colombo')->addHours(2)->format('Y-m-d\TH:00'),
        ]);
    }

    /** close | message | viewing (propose) */
    public function act(Request $request, string $inquiryId, string $action): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        try {
            [, $side] = $this->property->inquiry($user, $actor, $inquiryId);
        } catch (DomainException) {
            abort(404);
        }
        abort_unless($side === 'seeker', 404);
        try {
            match ($action) {
                'close' => $this->property->inquiryAction($user, $actor, $inquiryId, 'close', null),
                'message' => $this->property->send($user, $actor, $inquiryId, $request->validate(['body' => ['required', 'string', 'max:2000', self::TEXT]])['body']),
                default => $this->propose($request, $user, $actor, $inquiryId),
            };
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.property.inquiry', $inquiryId)->with('status', __('site.saved'));
    }

    private function propose(Request $request, User $user, Actor $actor, string $inquiryId): void
    {
        $this->on();
        $d = $request->validate(['starts_at' => ['required', 'date_format:Y-m-d\TH:i'], 'minutes' => ['nullable', 'integer', Rule::in([30, 60, 90, 120])]]);
        $this->property->proposeViewing($user, $actor, $inquiryId, Carbon::createFromFormat('Y-m-d\TH:i', $d['starts_at'], 'Asia/Colombo')->utc(), (int) ($d['minutes'] ?? 60));
    }

    /** confirm | decline | cancel (seeker side). */
    public function viewing(Request $request, string $viewingId, string $action): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:300', self::TEXT]]);
        try {
            $v = $this->property->viewingAction($user, $actor, $viewingId, $action, $d['reason'] ?? null);
        } catch (DomainException $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return $this->fail($e);
        }

        return redirect()->route('site.property.inquiry', $v->inquiry_id)->with('status', __('site.saved'));
    }

    /** Seeker: accept an exact offer version after acknowledging the shown lease-terms version, or decline it. */
    public function offer(Request $request, string $offerId, string $action): RedirectResponse
    {
        abort_unless($this->leaseOn(), 404);
        [$user, $actor] = $this->me($request);
        $o = PropertyLeaseOffer::query()->find($offerId);
        abort_if($o === null || $o->seeker_actor_id !== $actor->id, 404);
        try {
            if ($action === 'accept') {
                $d = $request->validate(['version' => ['required', 'integer', 'min:1'], 'terms_version' => ['required', 'integer', 'min:1'], 'acknowledge' => ['accepted']]);
                $l = $this->leases->accept($user, $actor, $offerId, (int) $d['version'], (int) $d['terms_version'], App::getLocale());

                return redirect()->route('site.property.lease', $l->id)->with('status', __('site.ls_accepted_msg'));
            }
            $this->leases->closeOffer($user, $actor, $offerId, 'decline');
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.property.inquiry', $o->inquiry_id)->with('status', __('site.saved'));
    }

    public function leases(Request $request): View
    {
        [$user, $actor] = $this->me($request);

        return view('site.property.leases', ['items' => $this->leases->myLeases($user, $actor)
            ->map(fn (PropertyLease $l) => $this->present->lease($l, $l->owner_actor_id === $actor->id ? 'owner' : 'seeker'))->all()]);
    }

    public function lease(Request $request, string $leaseId): View
    {
        [$user, $actor] = $this->me($request);
        try {
            [$l, $side] = $this->leases->lease($user, $actor, $leaseId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.property.lease', ['l' => $this->present->lease($l, $side, true), 'side' => $side, 'today' => today('Asia/Colombo')->toDateString()]);
    }

    /** cancel (before start, reason) · record (append-only). Owner confirm/decline stays in the app. */
    public function leaseAct(Request $request, string $leaseId, string $action): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        try {
            [, $side] = $this->leases->lease($user, $actor, $leaseId);
        } catch (DomainException) {
            abort(404);
        }
        try {
            if ($action === 'cancel') {
                $this->leases->transition($user, $actor, $leaseId, 'cancel', $request->validate(['reason' => ['required', 'string', 'max:300', self::TEXT]])['reason']);
            } else {
                $kinds = array_values(array_diff(LeaseService::EVENT_KINDS, $side === 'owner' ? [] : ['return']));
                $d = $request->validate(['kind' => ['required', Rule::in($kinds)], 'body' => ['required', 'string', 'min:2', 'max:2000', self::TEXT],
                    'amount' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,2})?$/']]);
                $this->leases->record($user, $actor, $leaseId, $d);
            }
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.property.lease', $leaseId)->with('status', __('site.saved'));
    }
}
