<?php

namespace App\Domain\Audit\Services;

use App\Domain\Audit\Models\AuditEvent;
use App\Domain\Identity\Models\User;
use App\Domain\Staff\Models\StaffUser;
use App\Support\Security\Redactor;
use App\Support\Security\Secrets;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes the append-only, hash-chained audit trail (SEC-07, ADR-016).
 *
 * hash = SHA-256(prev_hash + "\n" + canonical JSON of the event). Changing, removing or
 * re-ordering any stored event breaks every later hash; `php artisan ironworks:audit-verify` finds it.
 * Appends are serialized with a transaction-scoped advisory lock so the chain never forks.
 * The event joins the caller's transaction: if the action rolls back, so does its audit event.
 */
class AuditLog
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    private const LOCK_KEY = 7_201_501; // arbitrary constant for pg_advisory_xact_lock

    /** @param array<string, mixed> $metadata never put secrets here; it is redacted anyway */
    public function record(string $action, User|StaffUser|null $actor = null, ?Model $subject = null, array $metadata = []): AuditEvent
    {
        // Console commands have no caller address; HTTP requests (and HTTP tests) do.
        $ip = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip();

        return DB::transaction(function () use ($action, $actor, $subject, $metadata, $ip) {
            DB::select('SELECT pg_advisory_xact_lock(?)', [self::LOCK_KEY]);
            $prev = (string) (DB::table('audit_events')->orderByDesc('seq')->limit(1)->value('hash') ?? self::GENESIS);

            $event = new AuditEvent([
                'id' => (string) Str::uuid(),
                'occurred_at' => Carbon::now('UTC'),
                'actor_type' => match (true) {
                    $actor instanceof User => 'user',
                    $actor instanceof StaffUser => 'staff',
                    default => 'system',
                },
                'actor_id' => $actor?->getKey(),
                'action' => $action,
                'subject_type' => $subject !== null ? self::subjectType($subject) : null,
                'subject_id' => $subject?->getKey(),
                'request_id' => Context::get('request_id'),
                'ip_hash' => $ip !== null ? Secrets::keyedHash('audit-ip', $ip) : null,
                'metadata' => Redactor::array($metadata),
                'prev_hash' => $prev,
            ]);
            $event->hash = self::hashOf($event);
            $event->save();

            return $event;
        });
    }

    public static function hashOf(AuditEvent $event): string
    {
        $occurred = $event->occurred_at->utc()->format('Y-m-d\TH:i:s.u\Z');
        $payload = [
            'id' => $event->id,
            'occurred_at' => $occurred,
            'actor_type' => $event->actor_type,
            'actor_id' => $event->actor_id,
            'action' => $event->action,
            'subject_type' => $event->subject_type,
            'subject_id' => $event->subject_id,
            'request_id' => $event->request_id,
            'ip_hash' => $event->ip_hash,
            'metadata' => self::canonical($event->metadata ?? []),
        ];

        return hash('sha256', $event->prev_hash."\n".json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Short, stable name for the subject's kind, e.g. "organization", "staff_user". */
    private static function subjectType(Model $subject): string
    {
        return Str::snake(class_basename($subject));
    }

    /** Sort keys recursively so PostgreSQL jsonb key order never changes the hash. */
    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(self::canonical(...), $value);
        }
        ksort($value, SORT_STRING);

        return array_map(self::canonical(...), $value);
    }
}
