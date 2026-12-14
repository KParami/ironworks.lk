<?php

namespace App\Domain\Notifications\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email address check (IW-106): a one-time link valid for 24 hours. */
class VerifyEmailMail extends Mailable
{
    public function __construct(public readonly string $link) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('site.email_verify_subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.verify_email', with: ['link' => $this->link]);
    }
}
