<?php

namespace App\Domain\Billing\Services;

use App\Domain\Ads\Services\AdService;
use App\Domain\Audit\Services\AuditLog;
use App\Domain\Billing\Mail\BillingDocumentMail;
use App\Domain\Billing\Models\BillingProfile;
use App\Domain\Billing\Models\CreditNote;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Support\PaymentMethods;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Files\Models\StoredFile;
use App\Domain\Files\Support\FilePurpose;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\OwnerType;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Support\Api\DomainException;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Throwable;

/**
 * Platform invoices, bank-transfer payments, receipts and credit notes (BOP-08, FR-PAY-05/06, ADR-019).
 * Production invoicing is off until the legal entity and tax position are confirmed (billing.invoicing_enabled).
 */
class BillingService
{
    public function __construct(
        private readonly AuditLog $audit,
        private readonly ConfigService $config,
        private readonly ActorAccess $access,
        private readonly DocumentNumbers $numbers,
        private readonly LedgerService $ledger,
    ) {}

    // ---------------------------------------------------------------- billing profile

    public function profile(Actor $actor): BillingProfile
    {
        return BillingProfile::query()->firstOrNew(['actor_id' => $actor->id], ['billing_name' => $this->defaultName($actor)]);
    }

    /** @param array{billing_name: string, billing_email?: ?string, address?: ?string, tax_id?: ?string} $data */
    public function saveProfile(User $user, Actor $actor, array $data): BillingProfile
    {
        $this->access->authorize($user, $actor, OrgAbility::ManageBilling);
        $p = BillingProfile::query()->firstOrNew(['actor_id' => $actor->id]);
        $p->fill(['billing_name' => trim($data['billing_name']), 'billing_email' => $data['billing_email'] ?? null, 'address' => $data['address'] ?? null, 'tax_id' => $data['tax_id'] ?? null])->save();
        $this->audit->record('billing.profile_saved', $user, $p, []);

        return $p;
    }

    // ---------------------------------------------------------------- invoices

    /**
     * @param  list<array{description: string, quantity: int, unit_price: string, discount?: string, tax_rate?: string}>  $lines
     */
    public function issue(?StaffUser $by, Actor $actor, string $purpose, array $lines, ?string $notes = null, ?string $sourceType = null, ?string $sourceId = null): Invoice
    {
        if ($by !== null && ! $by->hasPermission(StaffPermission::FinancePrepare)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $v = $this->config->effectiveValues();
        if (! $v['billing.invoicing_enabled']) {
            throw new DomainException('billing.invoicing_disabled', 409);
        }
        if (! in_array($purpose, Invoice::PURPOSES, true) || $lines === [] || count($lines) > 20) {
            throw new DomainException('billing.invalid_invoice', 422);
        }
        $taxOn = (bool) $v['billing.tax_enabled'];
        $rows = [];
        $sub = $disc = $tax = 0;
        foreach (array_values($lines) as $i => $l) {
            try {
                $qty = (int) $l['quantity'];
                $unit = Money::toCents((string) $l['unit_price']);
                $discount = Money::toCents((string) ($l['discount'] ?? '0'));
                $rateBp = $taxOn ? Money::toCents((string) ($l['tax_rate'] ?? '0')) : 0; // "8.25" % → 825 basis points
            } catch (InvalidArgumentException) {
                throw new DomainException('billing.invalid_invoice', 422);
            }
            $gross = $qty * $unit;
            if ($qty < 1 || $qty > 10000 || $unit < 0 || $discount < 0 || $discount > $gross || $rateBp < 0 || $rateBp > 10000 || trim($l['description']) === '') {
                throw new DomainException('billing.invalid_invoice', 422);
            }
            $net = $gross - $discount;
            $lineTax = intdiv($net * $rateBp + 5000, 10000); // round half up to the cent
            $sub += $gross;
            $disc += $discount;
            $tax += $lineTax;
            $rows[] = ['position' => $i + 1, 'description' => trim($l['description']), 'quantity' => $qty, 'unit_price' => Money::fromCents($unit),
                'discount' => Money::fromCents($discount), 'tax_rate' => Money::fromCents($rateBp), 'tax_amount' => Money::fromCents($lineTax), 'line_total' => Money::fromCents($net + $lineTax)];
        }
        $total = $sub - $disc + $tax;
        if ($total <= 0) {
            throw new DomainException('billing.invalid_invoice', 422);
        }

        $invoice = DB::transaction(function () use ($by, $actor, $purpose, $rows, $sub, $disc, $tax, $total, $notes, $sourceType, $sourceId, $v) {
            $profile = $this->profile($actor);
            $invoice = new Invoice;
            $invoice->forceFill([
                'number' => $this->numbers->next('INV', (string) $v['billing.invoice_prefix'] ?: 'IW'),
                'actor_id' => $actor->id, 'purpose' => $purpose, 'status' => 'issued',
                'subtotal' => Money::fromCents($sub), 'discount_total' => Money::fromCents($disc), 'tax_total' => Money::fromCents($tax), 'total' => Money::fromCents($total),
                'paid_total' => '0.00',
                'bill_to' => $profile->toApi(),
                'seller' => $this->seller($v),
                'notes' => $notes === null ? null : (trim($notes) ?: null),
                'source_type' => $sourceType, 'source_id' => $sourceId,
                'issued_on' => now('Asia/Colombo')->toDateString(),
                'due_on' => now('Asia/Colombo')->addDays((int) $v['billing.payment_due_days'])->toDateString(),
                'created_by_staff_id' => $by?->id,
            ])->save();
            foreach ($rows as $r) {
                $invoice->lines()->forceCreate($r);
            }
            $this->audit->record('invoice.issued', $by, $invoice, ['number' => $invoice->number, 'total' => $invoice->total, 'purpose' => $purpose]);

            return $invoice;
        });
        $this->send($invoice->fresh(['lines']), 'invoice');

        return $invoice->fresh(['lines', 'payments']);
    }

    /** Cancel an unpaid invoice with a credit note for the full amount (corrections never edit the invoice). */
    public function cancel(StaffUser $staff, string $invoiceId, string $reason): CreditNote
    {
        if (! $staff->hasPermission(StaffPermission::FinanceApprove)) {
            throw new DomainException('auth.forbidden', 403);
        }

        return DB::transaction(function () use ($staff, $invoiceId, $reason) {
            $invoice = Invoice::query()->lockForUpdate()->find($invoiceId) ?? throw new DomainException('not_found', 404);
            if ($invoice->status !== 'issued' || Money::toCents($invoice->paid_total) > 0 || $invoice->payments()->whereIn('status', Payment::OPEN)->exists()) {
                throw new DomainException('billing.not_cancellable', 409);
            }
            $cn = new CreditNote;
            $cn->forceFill(['number' => $this->numbers->next('CN', 'CN'), 'invoice_id' => $invoice->id, 'amount' => $invoice->total, 'reason' => trim($reason), 'created_by_staff_id' => $staff->id])->save();
            $invoice->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
            $this->audit->record('invoice.cancelled', $staff, $invoice, ['number' => $invoice->number, 'credit_note' => $cn->number]);

            return $cn;
        });
    }

    // ---------------------------------------------------------------- payments

    public function submitPayment(User $user, Actor $actor, string $invoiceId, string $method, string $amount, string $paidOn, string $reference, ?string $slipFileId, string $channel = 'app'): Payment
    {
        $this->access->authorize($user, $actor, OrgAbility::ManageBilling);
        if (! in_array($method, PaymentMethods::CODES, true)) {
            throw new DomainException('billing.invalid_payment', 422);
        }
        // Only methods staff switched on for this channel (app/website) and that are ready (IW-072).
        if (! app(PaymentMethods::class)->isAvailable($method, $channel)) {
            throw new DomainException('billing.method_unavailable', 409);
        }
        $cents = $this->positive($amount);

        try {
            return DB::transaction(function () use ($user, $actor, $invoiceId, $method, $cents, $paidOn, $reference, $slipFileId) {
                $invoice = Invoice::query()->where('actor_id', $actor->id)->lockForUpdate()->find($invoiceId) ?? throw new DomainException('not_found', 404);
                if ($invoice->status !== 'issued') {
                    throw new DomainException('billing.not_payable', 409);
                }
                if ($cents > Money::toCents($invoice->total) - Money::toCents($invoice->paid_total)) {
                    throw new DomainException('billing.amount_too_high', 422);
                }
                if ($slipFileId !== null) {
                    $file = StoredFile::query()->where('id', $slipFileId)->where('owner_actor_id', $actor->id)->where('uploaded_by_user_id', $user->id)->first()
                        ?? throw new DomainException('not_found', 404);
                    if ($file->purpose !== FilePurpose::PaymentSlip || ! in_array($file->state, [StoredFile::QUARANTINED, StoredFile::CLEAN], true)) {
                        throw new DomainException('billing.slip_not_usable', 422);
                    }
                }
                $p = new Payment;
                $p->forceFill(['invoice_id' => $invoice->id, 'method' => $method, 'amount' => Money::fromCents($cents), 'paid_on' => $paidOn,
                    'reference' => trim($reference), 'slip_file_id' => $slipFileId, 'status' => 'submitted', 'submitted_by_user_id' => $user->id])->save();
                $this->audit->record('payment.submitted', $user, $p, ['invoice' => $invoice->number, 'amount' => $p->amount, 'method' => $method]);

                return $p;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw new DomainException(str_contains($e->getMessage(), 'payments_one_open') ? 'billing.payment_open' : 'billing.reference_used', 409);
        }
    }

    /** Staff record a payment received directly (cash at the office, transfer without a slip). */
    public function recordPayment(StaffUser $staff, string $invoiceId, string $method, string $amount, string $paidOn, string $reference): Payment
    {
        if (! $staff->hasPermission(StaffPermission::FinancePrepare) || ! in_array($method, ['bank_transfer', 'cash_deposit', 'cash', 'lankaqr'], true)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $cents = $this->positive($amount);

        try {
            return DB::transaction(function () use ($staff, $invoiceId, $method, $cents, $paidOn, $reference) {
                $invoice = Invoice::query()->lockForUpdate()->find($invoiceId) ?? throw new DomainException('not_found', 404);
                if ($invoice->status !== 'issued') {
                    throw new DomainException('billing.not_payable', 409);
                }
                if ($cents > Money::toCents($invoice->total) - Money::toCents($invoice->paid_total)) {
                    throw new DomainException('billing.amount_too_high', 422);
                }
                $p = new Payment;
                $p->forceFill(['invoice_id' => $invoice->id, 'method' => $method, 'amount' => Money::fromCents($cents), 'paid_on' => $paidOn, 'reference' => trim($reference), 'status' => 'submitted'])->save();
                $this->audit->record('payment.recorded', $staff, $p, ['invoice' => $invoice->number, 'amount' => $p->amount, 'method' => $method]);

                return $p;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw new DomainException(str_contains($e->getMessage(), 'payments_one_open') ? 'billing.payment_open' : 'billing.reference_used', 409);
        }
    }

    /** First check against the bank statement. Below the approval amount this confirms the payment. */
    public function check(StaffUser $staff, string $paymentId, bool $ok, ?string $note, ?string $messageToPayer): Payment
    {
        if (! $staff->hasPermission(StaffPermission::FinancePrepare)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $threshold = (int) $this->config->effectiveValues()['billing.second_approval_lkr'] * 100;

        $payment = DB::transaction(function () use ($staff, $paymentId, $ok, $note, $messageToPayer, $threshold) {
            $p = Payment::query()->lockForUpdate()->find($paymentId) ?? throw new DomainException('not_found', 404);
            if ($p->status !== 'submitted') {
                throw new DomainException('billing.payment_not_waiting', 409);
            }
            $p->forceFill(['checked_by_staff_id' => $staff->id, 'checked_at' => now(), 'staff_note' => $note === null ? null : (trim($note) ?: null)]);
            if (! $ok) {
                $p->forceFill(['status' => 'rejected', 'message_to_payer' => $this->required($messageToPayer)])->save();
                $this->audit->record('payment.rejected', $staff, $p, ['stage' => 'check']);

                return $p;
            }
            if (Money::toCents($p->amount) >= $threshold) {
                $p->forceFill(['status' => 'awaiting_approval'])->save();
                $this->audit->record('payment.checked', $staff, $p, ['amount' => $p->amount]);

                return $p;
            }

            return $this->confirm($p, $staff, null);
        });
        if ($payment->status === 'confirmed') {
            $this->send($payment->invoice()->with('lines')->first(), 'receipt', $payment);
        }

        return $payment;
    }

    /** Second person for payments at or above the approval amount (never the checker). */
    public function approve(StaffUser $staff, string $paymentId, bool $ok, ?string $note, ?string $messageToPayer): Payment
    {
        if (! $staff->hasPermission(StaffPermission::FinanceApprove)) {
            throw new DomainException('auth.forbidden', 403);
        }
        $payment = DB::transaction(function () use ($staff, $paymentId, $ok, $note, $messageToPayer) {
            $p = Payment::query()->lockForUpdate()->find($paymentId) ?? throw new DomainException('not_found', 404);
            if ($p->status !== 'awaiting_approval') {
                throw new DomainException('billing.payment_not_waiting', 409);
            }
            if ($p->checked_by_staff_id === $staff->id) {
                throw new DomainException('billing.same_person', 403);
            }
            if ($note !== null && trim($note) !== '') {
                $p->staff_note = trim(($p->staff_note ? $p->staff_note."\n" : '').trim($note));
            }
            if (! $ok) {
                $p->forceFill(['status' => 'rejected', 'approved_by_staff_id' => $staff->id, 'approved_at' => now(), 'message_to_payer' => $this->required($messageToPayer)])->save();
                $this->audit->record('payment.rejected', $staff, $p, ['stage' => 'approval']);

                return $p;
            }

            return $this->confirm($p, $this->staffById((string) $p->checked_by_staff_id), $staff);
        });
        if ($payment->status === 'confirmed') {
            $this->send($payment->invoice()->with('lines')->first(), 'receipt', $payment);
        }

        return $payment;
    }

    private function confirm(Payment $p, StaffUser $checker, ?StaffUser $approver): Payment
    {
        $invoice = Invoice::query()->lockForUpdate()->findOrFail($p->invoice_id);
        $paid = Money::toCents($invoice->paid_total) + Money::toCents($p->amount);
        if ($invoice->status !== 'issued' || $paid > Money::toCents($invoice->total)) {
            throw new DomainException('billing.not_payable', 409);
        }
        $entry = $this->ledger->postFromPayment($checker, $approver, $invoice->purpose, $p->amount, $p->paid_on->toDateString(),
            "Payment for invoice {$invoice->number}", (string) ($invoice->bill_to['billing_name'] ?? ''), $p->reference, $p->id);
        $p->forceFill([
            'status' => 'confirmed',
            'receipt_number' => $this->numbers->next('RC', 'RC'),
            'approved_by_staff_id' => $approver?->id,
            'approved_at' => $approver ? now() : null,
            'ledger_entry_id' => $entry->id,
        ])->save();
        $full = $paid === Money::toCents($invoice->total);
        $invoice->forceFill(['paid_total' => Money::fromCents($paid), 'status' => $full ? 'paid' : 'issued', 'paid_at' => $full ? now() : null])->save();
        if ($full) {
            app(AdService::class)->onInvoicePaid($invoice); // an advert goes live only after its invoice is paid (IW-071)
        }
        $this->audit->record('payment.confirmed', $approver ?? $checker, $p, ['invoice' => $invoice->number, 'receipt' => $p->receipt_number, 'amount' => $p->amount]);

        return $p;
    }

    // ---------------------------------------------------------------- helpers

    /** Bank details shown to signed-in payers (OD-25). Empty strings until staff fill them in. */
    public function paymentInstructions(): array
    {
        $v = $this->config->effectiveValues();

        return [
            'account_name' => $v['billing.bank_account_name'], 'bank' => $v['billing.bank_name'], 'branch' => $v['billing.bank_branch'],
            'account_number' => $v['billing.bank_account_number'], 'instructions' => $v['billing.payment_instructions'],
        ];
    }

    /** @return array<string, mixed> */
    private function seller(array $v): array
    {
        return [
            'trading_name' => $v['company.trading_name'], 'legal_name' => $v['company.legal_name'], 'registration_no' => $v['company.registration_no'],
            'tax_id' => $v['company.tax_id'], 'address' => $v['company.address'], 'phone' => $v['company.phone'], 'email' => $v['company.email'],
        ];
    }

    private function defaultName(Actor $actor): string
    {
        return $actor->owner_type === OwnerType::Organization
            ? (string) $actor->organization?->displayName()
            : (string) ($actor->user?->profile?->display_name ?? 'Customer');
    }

    private function positive(string $amount): int
    {
        try {
            $c = Money::toCents($amount);
        } catch (InvalidArgumentException) {
            throw new DomainException('billing.invalid_payment', 422);
        }
        if ($c <= 0) {
            throw new DomainException('billing.invalid_payment', 422);
        }

        return $c;
    }

    private function required(?string $message): string
    {
        $m = trim((string) $message);
        if (mb_strlen($m) < 5) {
            throw new DomainException('billing.message_required', 422);
        }

        return $m;
    }

    private function staffById(string $id): StaffUser
    {
        return StaffUser::query()->findOrFail($id);
    }

    /** Email after commit; a mail failure never undoes billing (the document stays in the app). */
    private function send(?Invoice $invoice, string $kind, ?Payment $payment = null): void
    {
        if ($invoice === null) {
            return;
        }
        $to = $invoice->bill_to['billing_email'] ?? null;
        if (! is_string($to) || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        try {
            Mail::to($to)->send(new BillingDocumentMail($invoice, $kind, $payment));
        } catch (Throwable $e) {
            Log::warning('billing.mail_failed', ['invoice' => $invoice->number, 'kind' => $kind, 'error' => $e::class]);
        }
    }
}
