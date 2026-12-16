<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Materials\Models\MaterialMessage;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialProduct;
use App\Domain\Materials\Services\MaterialPresenter;
use App\Domain\Materials\Services\MaterialService;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use App\Support\GuestPreview;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Building materials on the website (IW-093w) for customers: browse, see the exact total, order, and follow the order
 * (cancel early, report a problem, confirm receipt, private messages). Same rules as the app (MaterialService).
 * Pages exist only while the materials module is on for customers.
 */
class SiteMaterialController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    public function __construct(private readonly MaterialService $materials, private readonly MaterialPresenter $present) {}

    private function on(): void
    {
        abort_unless(app(FeatureGate::class)->enabled('materials', 'customer'), 404);
    }

    /** @return array{0: ?User, 1: ?Actor} */
    private function me(Request $request): array
    {
        /** @var ?AuthSession $s */
        $s = $request->attributes->get(AuthSession::class);

        return [$s?->user, $s?->user?->personalActor];
    }

    public function index(Request $request, CategoryService $categories): View
    {
        $this->on();
        $f = $request->validate([
            'category' => ['nullable', 'string', 'regex:/^[A-Z](\.[0-9]{2})?$/'], 'district' => ['nullable', Rule::in(array_keys(SriLankaGeo::DISTRICTS))],
            'q' => ['nullable', 'string', 'max:60'], 'in_stock' => ['nullable', 'boolean'],
        ]);
        $page = $this->materials->search($f)->paginate(20)->withQueryString();

        [$items, $preview] = GuestPreview::cut($request, collect($page->items())->map(fn (MaterialProduct $p) => $this->present->product($p, App::getLocale()))->all(), $page);

        return view('site.materials.index', ['items' => $items, 'preview' => $preview,
            'page' => $page, 'filters' => $f, 'families' => $categories->tree(App::getLocale(), 'materials'), 'districts' => SriLankaGeo::DISTRICTS]);
    }

    /** Up to four products side by side (IW-102); fewer than two found → back to the list with a message. */
    public function compare(Request $request): View|RedirectResponse
    {
        $this->on();
        $d = $request->validate(['ids' => ['nullable', 'array', 'max:4'], 'ids.*' => ['uuid']]);
        [$items, $completed] = $this->materials->compare($d['ids'] ?? []);
        if (count($items) < 2) {
            return redirect()->route('site.materials.index')->withErrors(['compare' => __('site.mc_pick')]);
        }

        return view('site.materials.compare', ['items' => array_map(fn (MaterialProduct $p) => $this->present->compared($p, App::getLocale(), $completed), $items)]);
    }

    public function show(Request $request, string $productId): View
    {
        $this->on();
        try {
            $p = $this->materials->publicProduct($productId);
        } catch (DomainException) {
            abort(404);
        }
        $q = $request->validate(['quantity' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'], 'fulfilment' => ['nullable', Rule::in(['collect', 'deliver'])]]);
        $total = null;
        if ($p->pricing === 'fixed' && ($q['quantity'] ?? null) !== null && Quantity::toMilli($q['quantity']) > 0) {
            $goods = Quantity::times((string) $p->price, $q['quantity']);
            $fee = ($q['fulfilment'] ?? 'collect') === 'deliver' && $p->delivery_fee !== null ? Money::toCents((string) $p->delivery_fee) : 0;
            $total = ['goods' => Money::fromCents($goods), 'fee' => Money::fromCents($fee), 'total' => Money::fromCents($goods + $fee)];
        }
        [$user] = $this->me($request);

        return view('site.materials.show', ['p' => $this->present->product($p, App::getLocale()), 'q' => $q, 'total' => $total, 'signedIn' => $user !== null,
            'districts' => SriLankaGeo::DISTRICTS, 'today' => today('Asia/Colombo')->toDateString()]);
    }

    public function order(Request $request, string $productId): RedirectResponse
    {
        $this->on();
        [$user, $actor] = $this->me($request);
        abort_if($actor === null, 404);
        $d = $request->validate([
            'quantity' => ['required', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'], 'fulfilment' => ['required', Rule::in(['collect', 'deliver'])],
            'site_district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'site_area' => ['nullable', 'string', 'max:60', self::TEXT],
            'needed_by' => ['nullable', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:500', self::TEXT],
        ]);
        try {
            $o = $this->materials->order($user, $actor, $productId, $d);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('site.materials.order', $o->id)->with('status', __('site.order_placed'));
    }

    public function mine(Request $request): View
    {
        [$user, $actor] = $this->me($request);
        abort_if($actor === null, 404);

        return view('site.materials.mine', ['items' => $this->materials->orders($user, $actor, 'customer')
            ->map(fn (MaterialOrder $o) => $this->present->order($o, App::getLocale(), $actor->id))->all()]);
    }

    public function showOrder(Request $request, string $orderId): View
    {
        [$user, $actor] = $this->me($request);
        abort_if($actor === null, 404);
        try {
            $o = $this->materials->orderFor($user, $actor, $orderId);
        } catch (DomainException) {
            abort(404);
        }
        abort_unless($o->customer_actor_id === $actor->id, 404);

        return view('site.materials.order', ['o' => $this->present->order($o, App::getLocale(), $actor->id),
            'messages' => $this->materials->messages($user, $actor, $orderId)->map(fn (MaterialMessage $m) => $this->present->message($m, $actor->id))->all()]);
    }

    public function act(Request $request, string $orderId, string $action): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        abort_if($actor === null, 404);
        try {
            if (! MaterialOrder::query()->whereKey($orderId)->where('customer_actor_id', $actor->id)->exists()) {
                throw new DomainException('not_found', 404);
            }
            match ($action) {
                'cancel' => $this->materials->cancel($user, $actor, $orderId, $request->validate(['reason' => ['nullable', 'string', 'max:300', self::TEXT]])['reason'] ?? null),
                'received' => $this->materials->confirmReceived($user, $actor, $orderId),
                'issue' => $this->materials->reportIssue($user, $actor, $orderId, $request->validate([
                    'kind' => ['required', Rule::in(['wrong', 'damaged', 'missing', 'quality', 'other'])], 'quantity' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
                    'description' => ['required', 'string', 'min:5', 'max:1000', self::TEXT], 'wants' => ['required', Rule::in(['replacement', 'refund', 'return', 'other'])], 'line_id' => ['nullable', 'uuid']])),
                'message' => $this->materials->send($user, $actor, $orderId, $request->validate(['body' => ['required', 'string', 'max:2000', self::TEXT]])['body']),
                default => abort(404),
            };
        } catch (DomainException $e) {
            return back()->withErrors(['form' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('site.materials.order', $orderId)->with('status', __('site.saved'));
    }
}
