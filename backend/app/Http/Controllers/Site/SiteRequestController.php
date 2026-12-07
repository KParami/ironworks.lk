<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Jobs\Services\RequestPresenter;
use App\Domain\Jobs\Services\RequestService;
use App\Domain\Reviews\Models\Review;
use App\Domain\Reviews\Services\ReviewService;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;

/**
 * Customer requests on the website (IW-052) for people without the app: post a request, compare quotes, talk to each
 * provider privately and accept one. Uses the same rules as the app (RequestService); acts for the personal profile.
 */
class SiteRequestController extends Controller
{
    public function __construct(private readonly RequestService $requests, private readonly RequestPresenter $present) {}

    /** @return array{0: User, 1: Actor} */
    private function me(Request $request): array
    {
        /** @var AuthSession $s */
        $s = $request->attributes->get(AuthSession::class);
        $actor = $s->user->personalActor ?? abort(404);

        return [$s->user, $actor];
    }

    public function index(Request $request): View
    {
        [$user, $actor] = $this->me($request);

        return view('site.requests.index', ['items' => $this->requests->mine($user, $actor)
            ->map(fn ($r) => $this->present->request($r, App::getLocale()) + ['quote_count' => (int) $r->quote_count])->all()]);
    }

    public function create(Request $request, CategoryService $categories): View
    {
        return view('site.requests.create', ['families' => $categories->tree(App::getLocale(), 'service_request'), 'districts' => SriLankaGeo::DISTRICTS,
            'preset' => (string) $request->query('category', '')]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        $data = $request->validate([
            'category' => ['required', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'title' => ['required', 'string', 'min:5', 'max:120', 'not_regex:/[<>]/'],
            'description' => ['required', 'string', 'min:20', 'max:3000', 'not_regex:/[<>]/'],
            'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'],
            'area' => ['nullable', 'string', 'max:60', 'not_regex:/[<>]/'],
            'timing' => ['required', 'in:urgent,this_week,this_month,flexible'],
            'budget_min' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'budget_max' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
        ]);
        try {
            $r = $this->requests->create($user, $actor, $data + ['source_locale' => App::getLocale()]);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('site.requests.show', $r->id)->with('status', __('site.request_posted'));
    }

    public function show(Request $request, string $requestId): View
    {
        [$user, $actor] = $this->me($request);
        try {
            $r = $this->requests->ownRequest($user, $actor, $requestId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.requests.show', ['r' => $this->present->request($r, App::getLocale()),
            'quotes' => $r->quotes->map(fn ($q) => $this->present->quote($q, $actor->id))->all(),
            'review' => Review::query()->where('request_id', $r->id)->first()?->toPublic()]);
    }

    public function cancel(Request $request, string $requestId): RedirectResponse
    {
        [$user, $actor] = $this->me($request);

        return $this->attempt(fn () => $this->requests->cancel($user, $actor, $requestId), __('site.request_cancelled'));
    }

    public function accept(Request $request, string $quoteId): RedirectResponse
    {
        [$user, $actor] = $this->me($request);

        return $this->attempt(fn () => $this->requests->accept($user, $actor, $quoteId), __('site.quote_accepted'));
    }

    public function complete(Request $request, string $requestId, ReviewService $reviews): RedirectResponse
    {
        [$user, $actor] = $this->me($request);

        return $this->attempt(fn () => $reviews->complete($user, $actor, $requestId), __('site.job_completed'));
    }

    public function review(Request $request, string $requestId, ReviewService $reviews): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        $data = $request->validate(['rating' => ['required', 'integer', 'min:1', 'max:5'], 'body' => ['nullable', 'string', 'max:1000', 'not_regex:/[<>]/']]);

        return $this->attempt(fn () => $reviews->create($user, $actor, $requestId, (int) $data['rating'], $data['body'] ?? null), __('site.review_thanks'));
    }

    public function thread(Request $request, string $quoteId): View
    {
        [$user, $actor] = $this->me($request);
        try {
            $q = $this->requests->participantQuote($user, $actor, $quoteId);
            $messages = $this->requests->messages($user, $actor, $quoteId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.requests.thread', ['q' => $this->present->quote($q, $actor->id), 'requestId' => $q->request_id,
            'messages' => $messages->map(fn ($m) => $this->present->message($m, $actor->id))->all()]);
    }

    public function send(Request $request, string $quoteId): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        return $this->attempt(fn () => $this->requests->send($user, $actor, $quoteId, $data['body']), null);
    }

    private function attempt(callable $fn, ?string $ok): RedirectResponse
    {
        try {
            $fn();
        } catch (DomainException $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return back()->withErrors(['form' => __('errors.'.$e->errorCode)]);
        }

        return $ok === null ? back() : back()->with('status', $ok);
    }
}
