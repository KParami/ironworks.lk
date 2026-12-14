<?php

namespace App\Domain\Notifications\Mail;

use App\Domain\Identity\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Facades\URL;

/** Generic notification email (IW-106): the same one line as push, a link to the website, and a one-click way to stop these emails. */
class NotificationMail extends Mailable
{
    public function __construct(public readonly string $line, public readonly User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->line);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.notification', with: [
            'line' => $this->line,
            'open' => url('/'),
            'stop' => URL::temporarySignedRoute('site.email.stop', now()->addDays(60), ['userId' => $this->user->id]),
        ]);
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.URL::temporarySignedRoute('site.email.stop', now()->addDays(60), ['userId' => $this->user->id]).'>',
        ]);
    }
}
