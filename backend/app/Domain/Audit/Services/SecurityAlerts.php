<?php

namespace App\Domain\Audit\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * High-risk security events (break-glass use, broken audit chain, refresh-token theft).
 * Always a critical log line; also an email when IRONWORKS_SECURITY_ALERT_EMAIL is set
 * and a real mailer is configured on the host (owner decision — no paid service needed).
 * The message carries the event name and IDs only, never personal data.
 */
class SecurityAlerts
{
    /** @param array<string, scalar|null> $ids */
    public function raise(string $event, array $ids = []): void
    {
        Log::critical('security_alert.'.$event, $ids);

        $to = (string) config('ironworks.security.alert_email');
        if ($to === '') {
            return;
        }
        $lines = collect($ids)->map(fn ($v, $k) => "{$k}: {$v}")->implode("\n");
        try {
            Mail::raw("IRONWORKS.LK security alert: {$event}\n\n{$lines}\n\nTime (UTC): ".now()->utc()->toIso8601String()
                ."\nSee docs/runbooks/AUDIT_LOG.md.", function ($m) use ($to, $event) {
                    $m->to($to)->subject('[IRONWORKS.LK] Security alert: '.$event);
                });
        } catch (Throwable $e) {
            // Alert delivery must never break the action; the critical log line above remains.
            Log::error('security_alert.mail_failed', ['event' => $event, 'error' => get_class($e)]);
        }
    }
}
