<?php

namespace App\Domain\Staff\ChangeRequests;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Config\Services\ConfigPublishHandler;
use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Support\Api\DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Maker-checker framework (CFG3-04): propose → (different, authorised person) approve → apply, or reject.
 * Rules enforced here AND in the database: checker ≠ maker; checker ≠ subject of the change.
 * Approval re-validates against current state, under row locks, so a stale or doubled approval fails.
 */
class ChangeRequestService
{
    /** @var array<string, ChangeHandler> */
    private array $handlers = [];

    public function __construct(private readonly AuditLog $audit)
    {
        foreach ([new StaffRoleChangeHandler, new StaffCreateHandler, app(ConfigPublishHandler::class)] as $handler) {
            $this->handlers[$handler->kind()] = $handler;
        }
    }

    public function handler(string $kind): ChangeHandler
    {
        return $this->handlers[$kind] ?? throw new DomainException('staff_change.invalid', 422);
    }

    /** @param array<string, mixed> $payload */
    public function propose(StaffUser $maker, string $kind, array $payload, string $reason): StaffChangeRequest
    {
        $handler = $this->handler($kind);
        if (! $maker->hasPermission($handler->proposePermission())) {
            throw new DomainException('auth.forbidden', 403);
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            throw new DomainException('staff_change.reason_required', 422);
        }
        [$clean, $targetId] = $handler->prepare($maker, $payload);

        return DB::transaction(function () use ($kind, $clean, $reason, $maker, $targetId, $handler) {
            $request = StaffChangeRequest::query()->create([
                'kind' => $kind, 'payload' => $clean, 'reason' => $reason,
                'maker_staff_id' => $maker->id, 'target_staff_id' => $targetId,
            ]);
            if ($handler instanceof ProposalAware) {
                $handler->proposed($request);
            }
            $this->audit->record('change_request.proposed', $maker, $request, ['kind' => $kind] + $clean);

            return $request;
        });
    }

    public function approve(StaffUser $checker, string $requestId, ?string $note = null): StaffChangeRequest
    {
        return DB::transaction(function () use ($checker, $requestId, $note) {
            $request = $this->lockedPending($requestId);
            $handler = $this->handler($request->kind);
            $this->assertMayDecide($checker, $request, $handler);

            $handler->apply($request, $checker);
            $request->forceFill([
                'state' => StaffChangeRequest::APPLIED, 'checker_staff_id' => $checker->id,
                'decision_note' => $note !== null ? mb_substr(trim($note), 0, 500) : null, 'decided_at' => now(),
            ])->save();
            $this->audit->record('change_request.approved_applied', $checker, $request, ['kind' => $request->kind, 'maker_id' => $request->maker_staff_id] + $request->payload);

            return $request;
        });
    }

    public function reject(StaffUser $checker, string $requestId, string $note): StaffChangeRequest
    {
        return DB::transaction(function () use ($checker, $requestId, $note) {
            $request = $this->lockedPending($requestId);
            $handler = $this->handler($request->kind);
            $this->assertMayDecide($checker, $request, $handler);
            $handler->closed($request, StaffChangeRequest::REJECTED);
            $request->forceFill([
                'state' => StaffChangeRequest::REJECTED, 'checker_staff_id' => $checker->id,
                'decision_note' => mb_substr(trim($note), 0, 500), 'decided_at' => now(),
            ])->save();
            $this->audit->record('change_request.rejected', $checker, $request, ['kind' => $request->kind]);

            return $request;
        });
    }

    /** The maker may withdraw their own pending request. */
    public function cancel(StaffUser $maker, string $requestId): StaffChangeRequest
    {
        return DB::transaction(function () use ($maker, $requestId) {
            $request = $this->lockedPending($requestId);
            if ($request->maker_staff_id !== $maker->id) {
                throw new DomainException('auth.forbidden', 403);
            }
            $this->handler($request->kind)->closed($request, StaffChangeRequest::CANCELLED);
            $request->forceFill(['state' => StaffChangeRequest::CANCELLED, 'decided_at' => now()])->save();
            $this->audit->record('change_request.cancelled', $maker, $request, ['kind' => $request->kind]);

            return $request;
        });
    }

    public function mayDecide(StaffUser $checker, StaffChangeRequest $request): bool
    {
        $handler = $this->handlers[$request->kind] ?? null;

        return $handler !== null && $request->state === StaffChangeRequest::PENDING
            && $checker->hasPermission($handler->approvePermission())
            && $checker->id !== $request->maker_staff_id && $checker->id !== $request->target_staff_id;
    }

    private function lockedPending(string $id): StaffChangeRequest
    {
        $request = StaffChangeRequest::query()->lockForUpdate()->find($id);
        if ($request === null) {
            throw new DomainException('not_found', 404);
        }
        if ($request->state !== StaffChangeRequest::PENDING) {
            throw new DomainException('staff_change.not_pending', 409);
        }

        return $request;
    }

    private function assertMayDecide(StaffUser $checker, StaffChangeRequest $request, ChangeHandler $handler): void
    {
        if ($checker->id === $request->maker_staff_id || $checker->id === $request->target_staff_id) {
            throw new DomainException('staff_change.self_approval', 403);
        }
        if (! $checker->hasPermission($handler->approvePermission())) {
            throw new DomainException('auth.forbidden', 403);
        }
    }
}
