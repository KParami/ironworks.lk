<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\PaymentQrCode;
use App\Domain\Billing\Services\BillingService;
use App\Domain\Billing\Services\PaymentQrService;
use App\Domain\Billing\Support\PaymentMethods;
use App\Domain\Identity\Models\Actor;
use App\Domain\Staff\Models\StaffUser;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Invoices and payment checks (BOP-08, FR-PAY-06). finance.prepare issues and checks; finance.approve approves and cancels. */
class BillingController extends Controller
{
    use HandlesDomainErrors;

    public function index(Request $request): View
    {
        $q = Invoice::query()->latest('issued_on')->latest('number');
        if (in_array($request->query('status'), ['issued', 'paid', 'cancelled'], true)) {
            $q->where('status', $request->query('status'));
        }
        if ($request->query('overdue') === '1') {
            $q->where('status', 'issued')->where('due_on', '<', now('Asia/Colombo')->toDateString());
        }

        return view('admin.billing.index', ['invoices' => $q->paginate(50)->withQueryString(), 'me' => $this->me(),
            'toCheck' => Payment::query()->whereIn('status', Payment::OPEN)->count()]);
    }

    /** Payment methods (IW-072): switches per channel, readiness, and the LankaQR image under maker-checker. */
    public function methods(PaymentMethods $methods): View
    {
        return view('admin.billing.methods', [
            'rows' => $methods->overview(),
            'activeQr' => PaymentQrCode::active(),
            'pendingQr' => PaymentQrCode::query()->with('uploader')->where('status', 'pending')->first(),
            'me' => $this->me(),
        ]);
    }

    public function uploadQr(Request $request, PaymentQrService $qr): RedirectResponse
    {
        $data = $request->validate(['qr' => ['required', 'file', 'max:2048', 'mimes:png,jpg,jpeg'], 'note' => ['nullable', 'string', 'max:300']]);

        return $this->attempt(fn () => $qr->upload($this->me(), $request->file('qr'), $data['note'] ?? null), __('admin.billing.qr_uploaded'));
    }

    public function decideQr(Request $request, string $qrId, PaymentQrService $qr): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:300']]);

        return $this->attempt(fn () => $qr->decide($this->me(), $qrId, (bool) $data['approve'], $data['note'] ?? null), __($data['approve'] ? 'admin.billing.qr_approved' : 'admin.billing.qr_rejected'));
    }

    public function qrImage(string $qrId, PaymentQrService $qr): Response
    {
        $code = PaymentQrCode::query()->find($qrId) ?? abort(404);

        return response($qr->png($code), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function create(Request $request): View
    {
        $actor = $request->query('actor') && preg_match('/^[0-9a-f-]{36}$/', (string) $request->query('actor')) ? Actor::query()->with(['organization', 'user.profile'])->find($request->query('actor')) : null;

        return view('admin.billing.create', ['actor' => $actor]);
    }

    public function store(Request $request, BillingService $billing): RedirectResponse
    {
        $data = $request->validate([
            'actor_id' => ['required', 'uuid'],
            'purpose' => ['required', Rule::in(Invoice::PURPOSES)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.description' => ['nullable', 'string', 'max:300'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'lines.*.unit_price' => ['nullable', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'lines.*.discount' => ['nullable', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'lines.*.tax_rate' => ['nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
        ]);
        $actor = Actor::query()->find($data['actor_id']) ?? abort(422);
        // Empty rows from the form are ignored.
        $lines = array_values(array_filter($data['lines'], fn ($l) => trim((string) ($l['description'] ?? '')) !== '' && ($l['unit_price'] ?? '') !== ''));
        $lines = array_map(fn ($l) => ['description' => (string) $l['description'], 'quantity' => (int) ($l['quantity'] ?? 1), 'unit_price' => (string) $l['unit_price'], 'discount' => (string) ($l['discount'] ?? '0') ?: '0', 'tax_rate' => (string) ($l['tax_rate'] ?? '0') ?: '0'], $lines);
        try {
            $invoice = $billing->issue($this->me(), $actor, $data['purpose'], $lines, $data['notes'] ?? null);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['action' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('admin.billing.show', $invoice->id)->with('status', __('admin.billing.issued'));
    }

    public function show(string $invoiceId): View
    {
        $invoice = Invoice::query()->with(['lines', 'payments.checker', 'payments.approver', 'creditNote', 'actor'])->find($invoiceId) ?? abort(404);

        return view('admin.billing.show', ['invoice' => $invoice, 'me' => $this->me()]);
    }

    public function print(string $invoiceId, BillingService $billing): \Illuminate\Http\Response
    {
        $invoice = Invoice::query()->with('lines')->find($invoiceId) ?? abort(404);

        return response()->view('billing.document', ['invoice' => $invoice, 'kind' => 'invoice', 'payment' => null, 'instructions' => $billing->paymentInstructions()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function cancel(Request $request, string $invoiceId, BillingService $billing): RedirectResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']])['reason'];

        return $this->attempt(fn () => $billing->cancel($this->me(), $invoiceId, $reason), __('admin.billing.cancelled'));
    }

    public function recordPayment(Request $request, string $invoiceId, BillingService $billing): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['bank_transfer', 'cash_deposit', 'cash', 'lankaqr'])],
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['required', 'string', 'min:3', 'max:80'],
        ]);

        return $this->attempt(fn () => $billing->recordPayment($this->me(), $invoiceId, $data['method'], $data['amount'], $data['paid_on'], $data['reference']), __('admin.billing.payment_recorded'));
    }

    public function payments(): View
    {
        return view('admin.billing.payments', [
            'payments' => Payment::query()->with(['invoice', 'checker'])->whereIn('status', Payment::OPEN)->orderBy('created_at')->paginate(50),
            'me' => $this->me(),
        ]);
    }

    public function decidePayment(Request $request, string $paymentId, BillingService $billing): RedirectResponse
    {
        $data = $request->validate([
            'stage' => ['required', Rule::in(['check', 'approve'])],
            'ok' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);
        $ok = (bool) $data['ok'];

        return $this->attempt(fn () => $data['stage'] === 'check'
            ? $billing->check($this->me(), $paymentId, $ok, $data['note'] ?? null, $data['message'] ?? null)
            : $billing->approve($this->me(), $paymentId, $ok, $data['note'] ?? null, $data['message'] ?? null), __($ok ? 'admin.billing.payment_ok' : 'admin.billing.payment_rejected'));
    }

    /** Slip viewer for finance staff: streamed, not cached, audited. */
    public function slip(string $paymentId, AuditLog $audit): Response
    {
        $p = Payment::query()->with('slip')->find($paymentId) ?? abort(404);
        if ($p->slip === null || $p->slip->state !== 'clean' || $p->slip->storage_key === null) {
            abort(409);
        }
        $audit->record('payment.slip_viewed', $this->me(), $p, []);
        $disk = Storage::disk((string) config('ironworks.files.disk'));
        $file = $p->slip;

        return response()->stream(function () use ($disk, $file) {
            echo $disk->get((string) $file->storage_key);
        }, 200, [
            'Content-Type' => $file->mime, 'Content-Disposition' => 'inline; filename="slip"', 'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    private function me(): StaffUser
    {
        /** @var StaffUser $me */
        $me = Auth::guard('staff')->user();

        return $me;
    }
}
