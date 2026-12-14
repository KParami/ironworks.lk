<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Domain\Jobs\Models\Quote;
use App\Domain\Jobs\Models\ServiceRequest;
use App\Domain\Jobs\Services\RequestPresenter;
use App\Domain\Jobs\Services\RequestService;
use App\Domain\Providers\Models\ProviderService;
use App\Domain\Providers\Services\ProviderProfileService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * My business → Services on the website (IW-051b, SUR-04): the same work a service provider does in the app — matching
 * requests, quotes (send, revise, withdraw), private messages per quote, and the public provider profile with services and
 * districts. Runs behind the `portal` middleware (chosen profile re-checked every request); every action goes through
 * RequestService / ProviderProfileService as that person for that profile, so the rules are exactly the app's.
 * Customers are never identified to the provider; no phone numbers or addresses are shown.
 */
class BusinessServicesController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    public function __construct(private readonly RequestService $requests, private readonly RequestPresenter $present,
        private readonly ProviderProfileService $profiles) {}

    private function ctx(Request $request): ActorContext
    {
        $ctx = $request->attributes->get(ActorContext::class);
        // The section exists only for profiles holding the service-provider role (active or being checked).
        abort_unless($ctx->actor->roles->contains(fn ($r) => $r->role === Role::ServiceProvider
            && in_array($r->status, ['active', 'pending_verification'], true)), 404);

        return $ctx;
    }

    private function moduleOn(): void
    {
        abort_unless(app(FeatureGate::class)->enabled('jobs', 'provider'), 404);
    }

    public function feed(Request $request): View
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();
        $error = null;
        $page = null;
        $mine = collect();
        try {
            $page = $this->requests->feed($ctx->user, $ctx->actor)->paginate(20)->withQueryString();
            $mine = Quote::query()->where('provider_actor_id', $ctx->actor->id)->whereIn('request_id', collect($page->items())->pluck('id'))->pluck('status', 'request_id');
        } catch (DomainException $e) {
            $error = $e->errorCode;
        }

        return view('site.business.requests', [
            'page' => $page, 'error' => $error,
            'items' => $page === null ? [] : collect($page->items())->map(fn (ServiceRequest $r) => $this->present->request($r, App::getLocale()) + ['my_quote_status' => $mine[$r->id] ?? null])->all(),
        ]);
    }

    public function request(Request $request, string $requestId): View
    {
        $ctx = $this->ctx($request);
        $this->moduleOn();
        try {
            $r = $this->requests->forProvider($ctx->user, $ctx->actor, $requestId);
        } catch (DomainException $e) {
            abort($e->status === 404 ? 404 : 403);
        }
        $q = Quote::query()->where('request_id', $r->id)->where('provider_actor_id', $ctx->actor->id)->first();

        return view('site.business.request', ['r' => $this->present->request($r, App::getLocale()),
            'q' => $q === null ? null : $this->present->quote($q, $ctx->actor->id), 'bases' => Quote::BASES]);
    }

    public function quote(Request $request, string $requestId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        abort_unless(app(FeatureGate::class)->enabled('quotes', 'provider'), 404);
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'price_basis' => ['required', Rule::in(Quote::BASES)],
            'unit' => ['nullable', 'string', 'max:30', self::TEXT],
            'includes' => ['nullable', Rule::in(['labour', 'material', 'both'])],
            'message' => ['required', 'string', 'min:10', 'max:2000', self::TEXT],
            'start_in_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:730'],
            'valid_days' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        return $this->attempt(fn () => $this->requests->submitQuote($ctx->user, $ctx->actor, $requestId, $data), __('site.bz_quote_sent'));
    }

    public function quotes(Request $request): View
    {
        $ctx = $this->ctx($request);
        try {
            $list = $this->requests->myQuotes($ctx->user, $ctx->actor);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.business.quotes', ['quotes' => $list->map(fn (Quote $q) => $this->present->quote($q, $ctx->actor->id) + [
            'request' => ['number' => $q->request->number, 'title' => $q->request->title, 'category_title' => $q->request->category->label(App::getLocale()),
                'status' => $this->present->request($q->request, App::getLocale())['status']],
        ])->all()]);
    }

    public function withdraw(Request $request, string $quoteId): RedirectResponse
    {
        $ctx = $this->ctx($request);

        return $this->attempt(fn () => $this->requests->withdraw($ctx->user, $ctx->actor, $quoteId), __('site.bz_quote_withdrawn'));
    }

    public function thread(Request $request, string $quoteId): View
    {
        $ctx = $this->ctx($request);
        try {
            $q = $this->requests->participantQuote($ctx->user, $ctx->actor, $quoteId);
            abort_unless($q->provider_actor_id === $ctx->actor->id, 404);
            $messages = $this->requests->messages($ctx->user, $ctx->actor, $quoteId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.business.thread', ['q' => $this->present->quote($q, $ctx->actor->id),
            'r' => $this->present->request($q->request()->with('category')->first(), App::getLocale()),
            'messages' => $messages->map(fn ($m) => $this->present->message($m, $ctx->actor->id))->all()]);
    }

    public function send(Request $request, string $quoteId): RedirectResponse
    {
        $ctx = $this->ctx($request);
        abort_unless(app(FeatureGate::class)->enabled('messaging', 'provider'), 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        return $this->attempt(fn () => $this->requests->send($ctx->user, $ctx->actor, $quoteId, $data['body']), null);
    }

    public function profile(Request $request, CategoryService $categories): View
    {
        $ctx = $this->ctx($request);
        $p = $this->profiles->get($ctx->user, $ctx->actor)?->loadMissing(['services.category', 'areas', 'actor']);

        return view('site.business.profile', [
            'p' => $p,
            'services' => $p === null ? [] : $p->services->map(fn (ProviderService $s) => $s->toApi(App::getLocale()))->values()->all(),
            'areas' => $p === null ? [] : $p->areas->pluck('district')->all(),
            'missing' => ProviderProfileService::missing($p),
            'families' => $categories->tree(App::getLocale(), 'service_request'),
            'districts' => SriLankaGeo::DISTRICTS, 'bases' => ProviderService::BASES, 'max' => ProviderProfileService::MAX_SERVICES,
        ]);
    }

    public function saveProfile(Request $request): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate([
            'public_name' => ['required', 'string', 'min:2', 'max:80', self::TEXT],
            'bio' => ['nullable', 'string', 'max:1000', self::TEXT],
            'bio_locale' => ['nullable', Rule::in(['en', 'si', 'ta'])],
            'years_experience' => ['nullable', 'integer', 'min:0', 'max:70'],
            'team_size' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'base_district' => ['nullable', 'string', 'regex:/^LK-[0-9]{2}$/'],
            'published' => ['required', 'boolean'],
        ]);

        return $this->attempt(fn () => $this->profiles->saveProfile($ctx->user, $ctx->actor, $data), __('site.bz_saved'));
    }

    public function saveServices(Request $request): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate([
            'rows' => ['present', 'array', 'max:'.ProviderProfileService::MAX_SERVICES],
            'rows.*.category' => ['nullable', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'rows.*.price_basis' => ['nullable', Rule::in(ProviderService::BASES)],
            'rows.*.price_amount' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'rows.*.unit' => ['nullable', 'string', 'max:30', self::TEXT],
            'rows.*.note' => ['nullable', 'string', 'max:200', self::TEXT],
        ]);
        // Empty rows (no service chosen) are ignored, like the form's spare rows.
        $items = collect($data['rows'])->filter(fn ($r) => ($r['category'] ?? '') !== '')->map(fn ($r) => [
            'category' => $r['category'], 'price_basis' => $r['price_basis'] ?? 'quote_only', 'price_amount' => ($r['price_amount'] ?? '') === '' ? null : $r['price_amount'],
            'unit' => ($r['unit'] ?? '') === '' ? null : $r['unit'], 'note' => ($r['note'] ?? '') === '' ? null : $r['note'],
        ])->values()->all();

        return $this->attempt(fn () => $this->profiles->saveServices($ctx->user, $ctx->actor, $items), __('site.bz_saved'));
    }

    public function saveAreas(Request $request): RedirectResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate(['districts' => ['nullable', 'array', 'max:25'], 'districts.*' => ['string', 'regex:/^LK-[0-9]{2}$/']]);

        return $this->attempt(fn () => $this->profiles->saveAreas($ctx->user, $ctx->actor, array_values($data['districts'] ?? [])), __('site.bz_saved'));
    }

    private function attempt(callable $fn, ?string $ok): RedirectResponse
    {
        try {
            $fn();
        } catch (DomainException $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return back()->withInput()->withErrors(['form' => __('errors.'.$e->errorCode)]);
        }

        return $ok === null ? back() : back()->with('status', $ok);
    }
}
