<?php

namespace App\Domain\Staff\ChangeRequests;

use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;

/** One kind of maker-checker change. New kinds (config publish, prices, refunds...) add a handler. */
interface ChangeHandler
{
    public function kind(): string;

    public function proposePermission(): StaffPermission;

    public function approvePermission(): StaffPermission;

    /**
     * Validates and normalises the payload; returns [payload, target staff id or null].
     * Throws App\Support\Api\DomainException on invalid input.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: array<string, mixed>, 1: string|null}
     */
    public function prepare(StaffUser $maker, array $payload): array;

    /** Re-validates against the current state and applies. Runs inside the approval transaction. */
    public function apply(StaffChangeRequest $request, StaffUser $checker): void;

    /** Called inside the transaction when a pending request is rejected or withdrawn. */
    public function closed(StaffChangeRequest $request, string $newState): void;

    /** One line for the approval queue, in the current language. Plain text (escaped by the view). */
    public function describe(StaffChangeRequest $request): string;

    /** Admin URL with the full detail/diff, or null. */
    public function detailUrl(StaffChangeRequest $request): ?string;
}
