<?php

namespace App\Http\Controllers\Site;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdPlacement;
use App\Domain\Ads\Services\AdDeliveryService;
use App\Domain\Ads\Services\AdService;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\PaymentQrCode;
use App\Domain\Billing\Services\BillingService;
use App\Domain\Billing\Services\PaymentQrService;
use App\Domain\Billing\Support\PaymentMethods;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Services\ActorAccess;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * My business → Adverts and Invoices on the website (IW-051h, SUR-04). For any selling profile, limited to people who
 * may manage billing for it (owner/manager of a business, or the person themself). Adverts: create and edit drafts
 * (placement, dates, districts, headline/text in en/si/ta, https link) with the server's price, send for review, cancel,
 * pause/resume a running one, and see impressions/clicks. The advert picture is uploaded in the app (file uploads go
 * through the scanned upload flow, OD-12), so a campaign without a picture cannot be sent from here either.
 * Invoices: billing details, list, invoice page with the payment methods staff switched on for the website, recording a
 * bank transfer / cash deposit / LankaQR payment (staff check it), a printable copy and the LankaQR image.
 * IRONWORKS.LK never takes card details here; activation of an advert still needs staff approval and a verified payment.
 */
class BusinessAdsBillingController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    public function __construct(private readonly AdService $ads, private readonly BillingService $billing, private readonly ActorAccess $access) {}

    private function ctx(Request $request, bool $mutating = false): ActorContext
    {
        $ctx = $request->attributes->get(ActorContext::class);
        if (! $this->access->can($ctx->user, $ctx->actor, OrgAbility::ManageBilling)) {
            abort(404);
        }
        if ($mutating) {
            try {
                $this->access->authorize($ctx->user, $ctx->actor, OrgAbility::ManageBilling, true);
            } catch (DomainException) {
                abort(403);
            }
        }

        return $ctx;
    }

    private function adsOn(): void
    {
        abort_unless(app(FeatureGate::class)->enabled('advertising', 'provider'), 404);
    }

    // ------------------------------------------------------------ adverts

    public function ads(Request $request, AdDeliveryService $delivery): View
    {
        $ctx = $this->ctx($request);

        return view('site.business.ad.list', ['on' => app(FeatureGate::class)->enabled('advertising', 'provider'),
            'campaigns' => AdCampaign::query()->with('placement')->where('actor_id', $ctx->actor->id)->latest()->limit(100)->get()
                ->map(fn (AdCampaign $c) => $c->toOwnerApi($delivery->totals($c->id)) + ['placement_name' => $this->placementName($c->placement)])->all()]);
    }

    public function newAd(Request $request): View
    {
        $this->ctx($request);
        $this->adsOn();

        return view('site.business.ad.form', $this->formData() + ['c' => null]);
    }

    public function ad(Request $request, AdDeliveryService $delivery, string $campaignId): View
    {
        $ctx = $this->ctx($request);
        $c = AdCampaign::query()->with('placement')->where('actor_id', $ctx->actor->id)->find($campaignId);
        abort_if($c === null, 404);

        return view('site.business.ad.form', $this->formData() + ['c' => $c->toOwnerApi($delivery->totals($c->id)) + ['placement_name' => $this->placementName($c->placement)]]);
    }

    /** @return array<string, mixed> */
    private function formData(): array
    {
        return ['placements' => AdPlacement::query()->where('active', true)->orderBy('code')->get()->filter(fn (AdPlacement $p) => $p->forSale())
            ->map(fn (AdPlacement $p) => ['code' => $p->code, 'name' => $this->placementName($p), 'price_per_day' => $p->price_per_day,
                'size' => $p->image_width.'×'.$p->image_height])->values()->all(),
            'rules' => $this->ads->rules(), 'districts' => SriLankaGeo::DISTRICTS];
    }

    private function placementName(?AdPlacement $p): string
    {
        $n = (array) ($p?->name ?? []);

        return (string) (($n[app()->getLocale()] ?? '') !== '' ? $n[app()->getLocale()] : ($n['en'] ?? $p?->code ?? ''));
    }

    public function saveAd(Request $request, ?string $campaignId = null): RedirectResponse
    {
        $ctx = $this->ctx($request, true);
        $this->adsOn();
        $d = $request->validate([
            'placement' => ['required', 'string', 'max:40'], 'title' => ['required', 'string', 'min:2', 'max:120', self::TEXT],
            'headline' => ['required', 'array:en,si,ta'], 'headline.*' => ['nullable', 'string', 'max:60', self::TEXT],
            'body' => ['nullable', 'array:en,si,ta'], 'body.*' => ['nullable', 'string', 'max:140', self::TEXT],
            'link_url' => ['nullable', 'string', 'max:300', 'starts_with:https://'],
            'districts' => ['nullable', 'array', 'max:25'], 'districts.*' => ['string', 'regex:/^LK-\d{2}$/'],
            'start_on' => ['required', 'date_format:Y-m-d'], 'end_on' => ['required', 'date_format:Y-m-d'],
        ]);
        $d['link_url'] = ($d['link_url'] ?? '') === '' ? null : $d['link_url'];
        try {
            $c = $this->ads->save($ctx->user, $ctx->actor, $campaignId, $d);
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.biz.ad', $c->id)->with('status', __('site.bz_saved'));
    }

    public function adAction(Request $request, string $campaignId, string $action): RedirectResponse
    {
        $ctx = $this->ctx($request, true);
        abort_unless(AdCampaign::query()->whereKey($campaignId)->where('actor_id', $ctx->actor->id)->exists(), 404);
        if ($action === 'submit') {
            $this->adsOn();
        }

        return $this->attempt(fn () => match ($action) {
            'submit' => $this->ads->submit($ctx->user, $ctx->actor, $campaignId),
            'cancel' => $this->ads->cancel($ctx->user, $ctx->actor, $campaignId),
            'pause' => $this->ads->setPaused($ctx->user, $ctx->actor, $campaignId, true),
            'resume' => $this->ads->setPaused($ctx->user, $ctx->actor, $campaignId, false),
            default => abort(404),
        }, __('site.adw_done_'.$action));
    }

    // ------------------------------------------------------------ billing

    public function billing(Request $request): View
    {
        $ctx = $this->ctx($request);

        return view('site.business.ad.billing', ['profile' => $this->billing->profile($ctx->actor)->toApi(),
            'invoices' => Invoice::query()->where('actor_id', $ctx->actor->id)->latest('issued_on')->latest('number')->limit(100)->get()->map(fn (Invoice $i) => $i->toApi())->all()]);
    }

    public function saveProfile(Request $request): RedirectResponse
    {
        $ctx = $this->ctx($request, true);
        $d = $request->validate([
            'billing_name' => ['required', 'string', 'min:2', 'max:160', self::TEXT], 'billing_email' => ['nullable', 'email:rfc', 'max:190'],
            'address' => ['nullable', 'string', 'max:500', self::TEXT], 'tax_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 \/-]+$/'],
        ]);

        return $this->attempt(fn () => $this->billing->saveProfile($ctx->user, $ctx->actor, $d), __('site.bz_saved'));
    }

    public function invoice(Request $request, PaymentMethods $methods, string $invoiceId): View
    {
        $i = $this->findInvoice($this->ctx($request), $invoiceId);

        return view('site.business.ad.invoice', ['i' => $i->toApi(true),
            'methods' => $i->status === 'issued' ? $methods->available('web') : []]);
    }

    public function print(Request $request, string $invoiceId): Response
    {
        $i = $this->findInvoice($this->ctx($request), $invoiceId);

        return response()->view('billing.document', ['invoice' => $i, 'kind' => 'invoice', 'payment' => null, 'instructions' => $this->billing->paymentInstructions()])
            ->header('Cache-Control', 'no-store, private')
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src 'self'");
    }

    public function pay(Request $request, string $invoiceId): RedirectResponse
    {
        $ctx = $this->ctx($request, true);
        $this->findInvoice($ctx, $invoiceId);
        $d = $request->validate([
            'method' => ['required', Rule::in(PaymentMethods::CODES)],
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:-1 year'],
            'reference' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[A-Za-z0-9 ._\/#-]+$/'],
        ]);

        return $this->attempt(fn () => $this->billing->submitPayment($ctx->user, $ctx->actor, $invoiceId, $d['method'], $d['amount'], $d['paid_on'], $d['reference'], null, 'web'),
            __('site.adw_payment_sent'));
    }

    public function lankaQr(Request $request, PaymentQrService $qr): Response
    {
        $this->ctx($request);
        $active = PaymentQrCode::active();
        abort_if($active === null, 404);

        return response($qr->png($active), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function findInvoice(ActorContext $ctx, string $invoiceId): Invoice
    {
        $i = Invoice::query()->with(['lines', 'payments', 'creditNote'])->where('actor_id', $ctx->actor->id)->find($invoiceId);
        abort_if($i === null, 404);

        return $i;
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
