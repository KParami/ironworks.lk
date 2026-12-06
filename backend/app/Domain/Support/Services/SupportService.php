<?php

namespace App\Domain\Support\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Files\Models\StoredFile;
use App\Domain\Files\Support\FilePurpose;
use App\Domain\Identity\Models\User;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Support\Models\SupportAttachment;
use App\Domain\Support\Models\SupportMessage;
use App\Domain\Support\Models\SupportTicket;
use App\Domain\Support\Support\BusinessHours;
use App\Support\Api\DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Support tickets (FR-COM-08, BOP-03). People see only their own tickets and never internal notes.
 * Staff with support.cases work the queue; attachments open only for the staff member holding the ticket.
 * Message text is never copied into the audit log.
 */
class SupportService
{
    public const MAX_ATTACHMENTS = 5;

    /** SLA factor per priority: urgent tickets get a quarter of the normal time. */
    private const FACTOR = ['low' => 2.0, 'normal' => 1.0, 'high' => 0.5, 'urgent' => 0.25];

    public function __construct(private readonly AuditLog $audit, private readonly ConfigService $config) {}

    // ------------------------------------------------------------ person

    /** @param list<string> $fileIds */
    public function open(User $user, string $mode, string $type, string $subject, string $body, ?string $related, array $fileIds): SupportTicket
    {
        if ($user->status === User::STATUS_DELETED) {
            throw new DomainException('auth.forbidden', 403);
        }
        if (! in_array($type, SupportTicket::TYPES, true)) {
            throw new DomainException('support.invalid_type', 422);
        }
        $v = $this->config->effectiveValues();

        return DB::transaction(function () use ($user, $mode, $type, $subject, $body, $related, $fileIds, $v) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first(); // serialise the open-ticket limit
            if (SupportTicket::query()->where('user_id', $user->id)->open()->count() >= (int) $v['support.max_open_tickets']) {
                throw new DomainException('support.too_many_open', 409);
            }
            $files = $this->usableFiles($user, $fileIds);
            $priority = $type === 'complaint' ? 'high' : 'normal';
            $number = (int) DB::selectOne("SELECT nextval('support_ticket_number_seq') AS n")->n;
            $ticket = new SupportTicket(['user_id' => $user->id, 'mode' => $mode, 'type' => $type, 'subject' => trim($subject), 'related_reference' => $related === null ? null : (trim($related) ?: null)]);
            $ticket->forceFill([
                'reference' => sprintf('IWT-%s-%06d', now('Asia/Colombo')->format('Y'), $number),
                'priority' => $priority,
                'last_activity_at' => now(),
            ] + $this->dueDates($priority, $v))->save();
            $this->addMessage($ticket, 'user', $user->id, null, $body, false, $files);
            $this->audit->record('support_ticket.opened', $user, $ticket, ['type' => $type, 'attachments' => count($files)]);

            return $ticket->fresh(['messages.attachments']);
        });
    }

    public function findForUser(User $user, string $ticketId): SupportTicket
    {
        // Another person's ticket looks exactly like a missing one.
        return SupportTicket::query()->with('messages.attachments')->where('user_id', $user->id)->find($ticketId)
            ?? throw new DomainException('not_found', 404);
    }

    /** @param list<string> $fileIds */
    public function userReply(User $user, string $ticketId, string $body, array $fileIds): SupportTicket
    {
        $reopenDays = (int) $this->config->effectiveValues()['support.reopen_days'];

        return DB::transaction(function () use ($user, $ticketId, $body, $fileIds, $reopenDays) {
            $ticket = SupportTicket::query()->where('user_id', $user->id)->lockForUpdate()->find($ticketId) ?? throw new DomainException('not_found', 404);
            if ($ticket->status === 'closed' || ($ticket->status === 'resolved' && $ticket->resolved_at->lt(now()->subDays($reopenDays)))) {
                throw new DomainException('support.closed', 409);
            }
            $files = $this->usableFiles($user, $fileIds);
            $reopened = $ticket->status === 'resolved';
            $ticket->forceFill([
                'status' => 'open',
                'last_activity_at' => now(),
                'reopen_count' => $ticket->reopen_count + ($reopened ? 1 : 0),
                'resolved_at' => $reopened ? null : $ticket->resolved_at,
                'csat_score' => $reopened ? null : $ticket->csat_score,
                'csat_comment' => $reopened ? null : $ticket->csat_comment,
            ])->save();
            $this->addMessage($ticket, 'user', $user->id, null, $body, false, $files);
            $this->audit->record($reopened ? 'support_ticket.reopened' : 'support_ticket.user_replied', $user, $ticket, ['attachments' => count($files)]);

            return $ticket->fresh(['messages.attachments']);
        });
    }

    public function rate(User $user, string $ticketId, int $score, ?string $comment): SupportTicket
    {
        if ($score < 1 || $score > 5) {
            throw new DomainException('support.invalid_rating', 422);
        }

        return DB::transaction(function () use ($user, $ticketId, $score, $comment) {
            $ticket = SupportTicket::query()->where('user_id', $user->id)->lockForUpdate()->find($ticketId) ?? throw new DomainException('not_found', 404);
            if (! in_array($ticket->status, ['resolved', 'closed'], true)) {
                throw new DomainException('support.not_resolved', 409);
            }
            if ($ticket->csat_score !== null) {
                throw new DomainException('support.already_rated', 409);
            }
            $ticket->forceFill(['csat_score' => $score, 'csat_comment' => $comment === null ? null : (trim($comment) ?: null)])->save();
            $this->audit->record('support_ticket.rated', $user, $ticket, ['score' => $score]);

            return $ticket->fresh(['messages.attachments']);
        });
    }

    // ------------------------------------------------------------ staff

    public function take(StaffUser $staff, string $ticketId): SupportTicket
    {
        return $this->assign($staff, $ticketId, $staff);
    }

    public function assign(StaffUser $by, string $ticketId, StaffUser $to): SupportTicket
    {
        if (! $to->hasPermission(StaffPermission::SupportCases) || ! $to->isActive()) {
            throw new DomainException('support.not_support_staff', 422);
        }

        return DB::transaction(function () use ($by, $ticketId, $to) {
            $ticket = $this->lock($ticketId);
            if ($ticket->status === 'closed') {
                throw new DomainException('support.closed', 409);
            }
            $from = $ticket->assigned_staff_id;
            $ticket->forceFill(['assigned_staff_id' => $to->id])->save();
            $this->audit->record('support_ticket.assigned', $by, $ticket, ['from' => $from, 'to' => $to->id]);

            return $ticket;
        });
    }

    public function staffReply(StaffUser $staff, string $ticketId, string $body, bool $internal, bool $resolve): SupportTicket
    {
        return DB::transaction(function () use ($staff, $ticketId, $body, $internal, $resolve) {
            $ticket = $this->lock($ticketId);
            if ($ticket->status === 'closed') {
                throw new DomainException('support.closed', 409);
            }
            if ($ticket->assigned_staff_id !== $staff->id) {
                throw new DomainException('support.not_your_ticket', 403);
            }
            $this->addMessage($ticket, 'staff', null, $staff->id, $body, $internal, []);
            if (! $internal) {
                $ticket->forceFill([
                    'first_response_at' => $ticket->first_response_at ?? now(),
                    'status' => $resolve ? 'resolved' : 'pending_user',
                    'resolved_at' => $resolve ? now() : $ticket->resolved_at,
                    'last_activity_at' => now(),
                ])->save();
            }
            $this->audit->record($internal ? 'support_ticket.note_added' : ($resolve ? 'support_ticket.resolved' : 'support_ticket.staff_replied'), $staff, $ticket, []);

            return $ticket;
        });
    }

    public function setPriority(StaffUser $staff, string $ticketId, string $priority): SupportTicket
    {
        if (! in_array($priority, SupportTicket::PRIORITIES, true)) {
            throw new DomainException('support.invalid_priority', 422);
        }
        $v = $this->config->effectiveValues();

        return DB::transaction(function () use ($staff, $ticketId, $priority, $v) {
            $ticket = $this->lock($ticketId);
            $old = $ticket->priority;
            // Due dates are recalculated from when the ticket was opened.
            $ticket->forceFill(['priority' => $priority] + $this->dueDates($priority, $v, $ticket->created_at))->save();
            $this->audit->record('support_ticket.priority_changed', $staff, $ticket, ['from' => $old, 'to' => $priority]);

            return $ticket;
        });
    }

    public function escalate(StaffUser $staff, string $ticketId, string $reason): SupportTicket
    {
        return DB::transaction(function () use ($staff, $ticketId, $reason) {
            $ticket = $this->lock($ticketId);
            if ($ticket->escalated || ! in_array($ticket->status, SupportTicket::OPEN, true)) {
                throw new DomainException('support.cannot_escalate', 409);
            }
            $ticket->forceFill(['escalated' => true, 'escalated_at' => now(), 'priority' => in_array($ticket->priority, ['low', 'normal'], true) ? 'high' : $ticket->priority])->save();
            $this->addMessage($ticket, 'staff', null, $staff->id, trim($reason), true, []);
            $this->audit->record('support_ticket.escalated', $staff, $ticket, []);

            return $ticket;
        });
    }

    /** Case-bound viewer: only the staff member holding the ticket opens its attachments (TRUST5-04). */
    public function attachmentForStaff(StaffUser $staff, string $ticketId, string $attachmentId): StoredFile
    {
        $ticket = SupportTicket::query()->find($ticketId) ?? throw new DomainException('not_found', 404);
        if ($ticket->assigned_staff_id !== $staff->id) {
            throw new DomainException('support.not_your_ticket', 403);
        }
        $att = SupportAttachment::query()->with('file')->whereHas('message', fn ($q) => $q->where('ticket_id', $ticket->id))->find($attachmentId)
            ?? throw new DomainException('not_found', 404);
        if ($att->file === null || $att->file->state !== StoredFile::CLEAN || $att->file->storage_key === null) {
            throw new DomainException('file.not_ready', 409);
        }
        $this->audit->record('support_ticket.attachment_viewed', $staff, $ticket, ['attachment_id' => $att->id]);

        return $att->file;
    }

    /** Resolved tickets close after the reopen window. Run hourly. */
    public function closeResolved(): int
    {
        $days = (int) $this->config->effectiveValues()['support.reopen_days'];

        return SupportTicket::query()->where('status', 'resolved')->where('resolved_at', '<', now()->subDays($days))
            ->update(['status' => 'closed', 'closed_at' => now(), 'updated_at' => now()]);
    }

    // ------------------------------------------------------------ internals

    /** @return array{first_response_due_at: Carbon, resolution_due_at: Carbon} */
    private function dueDates(string $priority, array $v, $from = null): array
    {
        $clock = BusinessHours::fromSettings($v);
        $from ??= now();
        $f = self::FACTOR[$priority];

        return [
            'first_response_due_at' => $clock->add($from, max(1, (int) round($v['support.first_response_hours'] * $f))),
            'resolution_due_at' => $clock->add($from, max(1, (int) round($v['support.resolution_hours'] * $f))),
        ];
    }

    /**
     * @param  list<string>  $fileIds
     * @return list<StoredFile>
     */
    private function usableFiles(User $user, array $fileIds): array
    {
        $fileIds = array_values(array_unique($fileIds));
        if (count($fileIds) > self::MAX_ATTACHMENTS) {
            throw new DomainException('support.too_many_attachments', 422);
        }
        $files = [];
        foreach ($fileIds as $id) {
            $file = StoredFile::query()->where('id', $id)->where('uploaded_by_user_id', $user->id)->first() ?? throw new DomainException('not_found', 404);
            if ($file->purpose !== FilePurpose::SupportAttachment || ! in_array($file->state, [StoredFile::QUARANTINED, StoredFile::CLEAN], true)) {
                throw new DomainException('support.file_not_usable', 422);
            }
            if (SupportAttachment::query()->where('file_id', $file->id)->exists()) {
                throw new DomainException('support.file_already_used', 409);
            }
            $files[] = $file;
        }

        return $files;
    }

    /** @param list<StoredFile> $files */
    private function addMessage(SupportTicket $ticket, string $authorType, ?string $userId, ?string $staffId, string $body, bool $internal, array $files): SupportMessage
    {
        $m = SupportMessage::query()->create(['ticket_id' => $ticket->id, 'author_type' => $authorType, 'author_user_id' => $userId, 'author_staff_id' => $staffId, 'body' => trim($body), 'internal' => $internal]);
        foreach ($files as $f) {
            $m->attachments()->create(['file_id' => $f->id]);
        }

        return $m;
    }

    private function lock(string $ticketId): SupportTicket
    {
        return SupportTicket::query()->lockForUpdate()->find($ticketId) ?? throw new DomainException('not_found', 404);
    }
}
