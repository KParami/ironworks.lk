<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Property\Models\PropertyInquiry;
use App\Domain\Property\Models\PropertyListing;
use App\Domain\Property\Models\PropertyMessage;
use App\Domain\Property\Services\PropertyPresenter;
use App\Domain\Property\Services\PropertyService;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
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

    public function __construct(private readonly PropertyService $property, private readonly PropertyPresenter $present) {}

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

        return view('site.property.index', [
            'filters' => $f, 'page' => $page, 'items' => collect($page->items())->map(fn (PropertyListing $l) => $this->present->listing($l))->all(),
            'families' => $categories->tree(App::getLocale(), 'property'), 'districts' => SriLankaGeo::DISTRICTS,
        ]);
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

        return view('site.property.inquiry', [
            'i' => $this->present->inquiry($i, $side), 'side' => $side,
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
}
