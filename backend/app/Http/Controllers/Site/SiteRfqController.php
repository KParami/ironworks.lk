<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialQuote;
use App\Domain\Materials\Models\MaterialQuoteMessage;
use App\Domain\Materials\Models\MaterialRfq;
use App\Domain\Materials\Services\RfqPresenter;
use App\Domain\Materials\Services\RfqService;
use App\Http\Controllers\Api\V1\MaterialRfqController;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;

/**
 * Material requests for quotation on the website (IW-098w), customer side: post a request with several lines, compare
 * supplier quotes (latest version), accept the exact version, messages. Supplier tools stay in the app.
 */
class SiteRfqController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    public function __construct(private readonly RfqService $rfqs, private readonly RfqPresenter $present) {}

    private function on(): void
    {
        abort_unless(app(FeatureGate::class)->enabled('materials', 'customer'), 404);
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

    public function index(Request $request): View
    {
        [$user, $actor] = $this->me($request);

        return view('site.rfqs.index', ['items' => $this->rfqs->mine($user, $actor)->map(fn (MaterialRfq $r) => $this->present->rfq($r->load('items'), 'owner'))->all()]);
    }

    public function create(Request $request, CategoryService $categories): View
    {
        $this->on();
        $this->me($request);
        $cats = [];
        foreach ($categories->tree(App::getLocale(), 'materials') as $f) {
            foreach ($f['children'] as $c) {
                $cats[] = ['code' => $c['code'], 'title' => $c['title']];
            }
        }

        return view('site.rfqs.create', ['cats' => $cats, 'districts' => SriLankaGeo::DISTRICTS, 'units' => RfqService::UNITS,
            'lines' => max(3, count((array) $request->old('items', [])))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->on();
        [$user, $actor] = $this->me($request);
        // Empty rows of the form are dropped before validation.
        $items = array_values(array_filter((array) $request->input('items', []), fn ($i) => is_array($i) && trim((string) ($i['description'] ?? '')) !== ''));
        $request->merge(['items' => $items, 'alternatives_allowed' => $request->boolean('alternatives_allowed')]);
        $d = $request->validate(MaterialRfqController::rfqRules());
        try {
            $r = $this->rfqs->create($user, $actor, $d);
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.rfqs.show', $r->id)->with('status', __('site.rfq_sent'));
    }

    public function show(Request $request, string $rfqId): View
    {
        [$user, $actor] = $this->me($request);
        try {
            $r = $this->rfqs->own($user, $actor, $rfqId);
        } catch (DomainException) {
            abort(404);
        }

        return view('site.rfqs.show', ['r' => $this->present->rfq($r, 'owner'),
            'quotes' => $r->quotes->sortBy(fn (MaterialQuote $q) => (float) ($q->versions->last()?->total ?? PHP_INT_MAX))
                ->map(fn (MaterialQuote $q) => $this->present->quote($q, 'customer', false))->values()->all()]);
    }

    /** close | cancel | accept */
    public function act(Request $request, string $rfqId, string $action): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        try {
            if ($action === 'accept') {
                $r = $this->rfqs->accept($user, $actor, $rfqId, $request->validate(['version_id' => ['required', 'uuid']])['version_id']);
                $orderId = MaterialOrder::query()->where('quote_version_id', $r->accepted_version_id)->value('id');

                // The accepted quote is now an order (IW-101): continue there.
                return redirect()->route('site.materials.order', $orderId)->with('status', __('site.mq_ordered'));
            } else {
                $this->rfqs->customerAction($user, $actor, $rfqId, $action);
            }
        } catch (DomainException $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return $this->fail($e);
        }

        return redirect()->route('site.rfqs.show', $rfqId)->with('status', __('site.saved'));
    }

    public function quote(Request $request, string $quoteId): View
    {
        [$user, $actor] = $this->me($request);
        try {
            [$q, $side] = $this->rfqs->quote($user, $actor, $quoteId);
            $messages = $this->rfqs->messages($user, $actor, $quoteId);
        } catch (DomainException) {
            abort(404);
        }
        abort_unless($side === 'customer', 404);

        return view('site.rfqs.quote', ['q' => $this->present->quote($q, 'customer'),
            'messages' => $messages->map(fn (MaterialQuoteMessage $m) => $this->present->message($m, $actor->id))->all()]);
    }

    public function message(Request $request, string $quoteId): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        try {
            [, $side] = $this->rfqs->quote($user, $actor, $quoteId);
            abort_unless($side === 'customer', 404);
            $this->rfqs->send($user, $actor, $quoteId, $request->validate(['body' => ['required', 'string', 'max:2000', self::TEXT]])['body']);
        } catch (DomainException $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return $this->fail($e);
        }

        return redirect()->route('site.rfqs.quote', $quoteId)->with('status', __('site.saved'));
    }
}
