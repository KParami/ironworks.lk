<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\PaymentQrCode;
use App\Domain\Billing\Services\BillingService;
use App\Domain\Billing\Services\PaymentQrService;
use App\Domain\Billing\Support\PaymentMethods;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Services\ActorAccess;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Invoices and payments of the profile in X-Actor-Id (BOP-08). Personal profile: its owner;
 * business: owners only (manage_billing). Another profile's invoice looks missing.
 */
class BillingController extends Controller
{
    public function __construct(private readonly BillingService $billing, private readonly ActorAccess $access) {}

    private function ctx(Request $request, bool $mutating = false): ActorContext
    {
        $ctx = $request->attributes->get(ActorContext::class);
        $this->access->authorize($ctx->user, $ctx->actor, OrgAbility::ManageBilling, $mutating);

        return $ctx;
    }

    public function profile(Request $request): JsonResponse
    {
        return response()->json($this->billing->profile($this->ctx($request)->actor)->toApi());
    }

    public function saveProfile(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request, true);
        $data = $request->validate([
            'billing_name' => ['required', 'string', 'min:2', 'max:160'],
            'billing_email' => ['nullable', 'email:rfc', 'max:190'],
            'address' => ['nullable', 'string', 'max:500'],
            'tax_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 \/-]+$/'],
        ]);

        return response()->json($this->billing->saveProfile($ctx->user, $ctx->actor, $data)->toApi());
    }

    public function invoices(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $list = Invoice::query()->where('actor_id', $ctx->actor->id)->latest('issued_on')->latest('number')->limit(100)->get();

        return response()->json(['data' => $list->map(fn (Invoice $i) => $i->toApi())->values()]);
    }

    public function show(Request $request, string $invoiceId): JsonResponse
    {
        $invoice = $this->find($request, $invoiceId);

        $channel = $request->query('channel') === 'web' ? 'web' : 'app';

        return response()->json($invoice->toApi(true) + [
            'payment_instructions' => $invoice->status === 'issued' ? $this->billing->paymentInstructions() : null,
            // Methods switched on by staff for this channel and ready to use (IW-072).
            'payment_methods' => $invoice->status === 'issued' ? app(PaymentMethods::class)->available($channel) : [],
        ]);
    }

    /** Printable copy (HTML) for the website and "save as PDF" in a browser. */
    public function print(Request $request, string $invoiceId): Response
    {
        $invoice = $this->find($request, $invoiceId);

        return response()->view('billing.document', ['invoice' => $invoice, 'kind' => 'invoice', 'payment' => null, 'instructions' => $this->billing->paymentInstructions()])
            ->header('Cache-Control', 'no-store, private')
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src 'self'");
    }

    public function pay(Request $request, string $invoiceId): JsonResponse
    {
        $ctx = $this->ctx($request, true);
        $data = $request->validate([
            'method' => ['required', Rule::in(PaymentMethods::CODES)],
            'channel' => ['sometimes', Rule::in(['app', 'web'])],
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:-1 year'],
            'reference' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[A-Za-z0-9 ._\/#-]+$/'],
            'slip_file_id' => ['nullable', 'uuid'],
        ]);
        $p = $this->billing->submitPayment($ctx->user, $ctx->actor, $invoiceId, $data['method'], $data['amount'], $data['paid_on'], $data['reference'], $data['slip_file_id'] ?? null, $data['channel'] ?? 'app');

        return response()->json($p->toApi(), 201);
    }

    /** The approved LankaQR image, for signed-in payers only (not public, not cached by shared caches). */
    public function lankaQr(Request $request, PaymentQrService $qr): Response
    {
        $this->ctx($request);
        $active = PaymentQrCode::active() ?? throw new DomainException('not_found', 404);

        return response($qr->png($active), 200, [
            'Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff', 'ETag' => '"'.$active->sha256.'"',
        ]);
    }

    private function find(Request $request, string $invoiceId): Invoice
    {
        $ctx = $this->ctx($request);

        return Invoice::query()->with(['lines', 'payments', 'creditNote'])->where('actor_id', $ctx->actor->id)->find($invoiceId)
            ?? throw new DomainException('not_found', 404);
    }
}
