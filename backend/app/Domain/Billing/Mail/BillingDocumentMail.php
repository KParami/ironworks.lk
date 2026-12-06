<?php

namespace App\Domain\Billing\Mail;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Payment;
use App\Domain\Config\Services\ConfigService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Invoice or receipt email (OD-24: sent through the hosting mailbox configured in .env). */
class BillingDocumentMail extends Mailable
{
    public function __construct(public readonly Invoice $invoice, public readonly string $kind, public readonly ?Payment $payment = null) {}

    public function envelope(): Envelope
    {
        $v = app(ConfigService::class)->effectiveValues();
        $from = filter_var($v['mail.from_address'], FILTER_VALIDATE_EMAIL) ? new Address($v['mail.from_address'], $v['mail.from_name']) : null;
        $subject = $this->kind === 'receipt'
            ? __('billing.mail_receipt_subject', ['number' => $this->payment?->receipt_number, 'invoice' => $this->invoice->number])
            : __('billing.mail_invoice_subject', ['number' => $this->invoice->number]);

        return new Envelope(from: $from, subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'billing.document', with: ['invoice' => $this->invoice, 'kind' => $this->kind, 'payment' => $this->payment, 'instructions' => null]);
    }
}
