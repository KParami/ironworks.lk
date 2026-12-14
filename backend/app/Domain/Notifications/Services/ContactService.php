<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Mail\VerifyEmailMail;
use App\Support\Api\DomainException;
use App\Support\Security\Secrets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * A person's email for notifications and their SMS/email switches (IW-106). An address is used only after its owner
 * opens the one-time link (24 hours). The answer never says whether an address belongs to someone else.
 */
class ContactService
{
    public function __construct(private readonly AuditLog $audit) {}

    /** Starts the check for a new address, or removes the address when null. */
    public function setEmail(User $user, ?string $email): void
    {
        if ($email === null) {
            $user->forceFill(['email' => null, 'email_verified_at' => null, 'pending_email' => null, 'email_token_hash' => null, 'email_token_expires_at' => null])->save();
            $this->audit->record('account.email_removed', $user, $user);

            return;
        }
        $email = mb_strtolower(trim($email));
        if ($user->email !== null && mb_strtolower($user->email) === $email) {
            return;
        }
        $token = Str::random(48);
        $user->forceFill(['pending_email' => $email, 'email_token_hash' => Secrets::keyedHash('email', $token), 'email_token_expires_at' => now()->addDay()])->save();
        $this->audit->record('account.email_requested', $user, $user);
        try {
            Mail::to($email)->locale($user->preferred_locale)->send(new VerifyEmailMail(rtrim((string) config('app.url'), '/').'/email/verify?token='.$token));
        } catch (Throwable $e) {
            Log::warning('email.verify_mail_failed', ['error' => $e::class]);
        }
    }

    /** Confirms the address behind a link. Errors: expired/unknown link, or the address is already used by another account. */
    public function verify(string $token): User
    {
        return DB::transaction(function () use ($token) {
            $user = User::query()->where('email_token_hash', Secrets::keyedHash('email', $token))->lockForUpdate()->first();
            if ($user === null || $user->pending_email === null || $user->email_token_expires_at === null || $user->email_token_expires_at->isPast()) {
                throw new DomainException('email.link_invalid', 422);
            }
            if (User::query()->where('email', $user->pending_email)->whereKeyNot($user->id)->exists()) {
                $user->forceFill(['pending_email' => null, 'email_token_hash' => null, 'email_token_expires_at' => null])->save();
                throw new DomainException('email.in_use', 409);
            }
            $user->forceFill(['email' => $user->pending_email, 'email_verified_at' => now(), 'pending_email' => null, 'email_token_hash' => null,
                'email_token_expires_at' => null])->save();
            $this->audit->record('account.email_verified', $user, $user);

            return $user;
        });
    }

    /** @param array{sms?: bool, email?: bool} $channels */
    public function setChannels(User $user, array $channels): User
    {
        $user->forceFill(array_filter(['notify_sms' => $channels['sms'] ?? null, 'notify_email' => $channels['email'] ?? null], fn ($v) => $v !== null))->save();
        $this->audit->record('account.notify_channels', $user, $user, ['sms' => $user->notify_sms, 'email' => $user->notify_email]);

        return $user;
    }
}
