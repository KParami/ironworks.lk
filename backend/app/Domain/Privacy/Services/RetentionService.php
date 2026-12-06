<?php

namespace App\Domain\Privacy\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Files\Models\StoredFile;
use App\Domain\Identity\Models\User;
use App\Domain\Privacy\Models\LegalHold;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Scheduled retention (PRIV-04, OD-17 direction 2026-12-07 — provisional periods, legal review
 * before production). Periods come from approval-controlled settings. Legal holds are respected.
 * Application logs rotate by LOG_DAILY_DAYS; audit events are only counted here (their deletion
 * needs an approved anonymisation design that keeps the hash chain verifiable).
 */
class RetentionService
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly AccountDeletionService $accounts,
        private readonly AuditLog $audit,
    ) {}

    /** @return array<string, int> what was (or would be, on a dry run) removed per data class */
    public function run(bool $dryRun = false): array
    {
        $v = $this->config->effectiveValues();
        $now = now();
        $counts = [];

        $otp = DB::table('otp_challenges')->where('expires_at', '<', $now->copy()->subHours((int) $v['retention.otp_hours']));
        $counts['otp_challenges'] = $dryRun ? $otp->count() : $otp->delete();

        $tokenCut = $now->copy()->subDays((int) $v['retention.token_days']);
        $access = DB::table('auth_access_tokens')->where('expires_at', '<', $tokenCut);
        $counts['access_tokens'] = $dryRun ? $access->count() : $access->delete();
        $refresh = DB::table('auth_refresh_tokens')->where('expires_at', '<', $tokenCut);
        $counts['refresh_tokens'] = $dryRun ? $refresh->count() : $refresh->delete();
        $sessions = DB::table('auth_sessions')->whereNotNull('revoked_at')->where('revoked_at', '<', $tokenCut);
        $counts['revoked_sessions'] = $dryRun ? $sessions->count() : $sessions->delete(); // their tokens cascade

        $idem = DB::table('idempotency_keys')->where('created_at', '<', $now->copy()->subHours((int) $v['retention.idempotency_hours']));
        $counts['idempotency_keys'] = $dryRun ? $idem->count() : $idem->delete();

        // Closed files: rejected, infected or never-uploaded intents. Clean/quarantined files are not touched here.
        $counts['closed_files'] = 0;
        $disk = Storage::disk((string) config('ironworks.files.disk'));
        StoredFile::query()->whereIn('state', [StoredFile::REJECTED, StoredFile::INFECTED, StoredFile::EXPIRED])
            ->where('updated_at', '<', $now->copy()->subDays((int) $v['retention.closed_file_days']))
            ->orderBy('updated_at')->limit(1000)->get()
            ->each(function (StoredFile $f) use ($dryRun, $disk, &$counts) {
                if (LegalHold::isHeld('file', $f->id)) {
                    return;
                }
                if (! $dryRun) {
                    if ($f->storage_key !== null) {
                        $disk->delete($f->storage_key);
                    }
                    $f->delete();
                }
                $counts['closed_files']++;
            });

        // Accounts whose recovery window has ended.
        $counts['accounts_deleted'] = 0;
        $counts['accounts_on_hold'] = 0;
        User::query()->where('status', User::STATUS_DELETION_PENDING)->where('deletion_due_at', '<=', $now)->limit(500)->get()
            ->each(function (User $u) use ($dryRun, &$counts) {
                if (LegalHold::isHeld('user', $u->id)) {
                    $counts['accounts_on_hold']++;

                    return;
                }
                if ($dryRun || $this->accounts->finalize($u)) {
                    $counts['accounts_deleted']++;
                }
            });

        $counts['audit_events_past_period_not_deleted'] = DB::table('audit_events')
            ->where('occurred_at', '<', $now->copy()->subMonths((int) $v['retention.audit_months']))->count();

        if (! $dryRun) {
            $this->audit->record('retention.run', null, null, $counts);
        }

        return $counts;
    }
}
