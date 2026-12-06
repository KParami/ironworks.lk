<?php

namespace App\Domain\Staff\ChangeRequests;

use App\Domain\Staff\Models\StaffChangeRequest;

/** Handlers that must mark their subject as "waiting for approval" in the proposal transaction. */
interface ProposalAware
{
    public function proposed(StaffChangeRequest $request): void;
}
