<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Staff\ChangeRequests\ChangeRequestService;
use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\MfaService;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Admin home. Real work areas (config, verification, moderation...) arrive from IW-020 on. */
class DashboardController extends Controller
{
    public function __invoke(MfaService $mfa, ChangeRequestService $changes): View
    {
        /** @var StaffUser $staff */
        $staff = Auth::guard('staff')->user();

        return view('admin.dashboard', [
            'staff' => $staff,
            'roles' => $staff->roles(),
            'recoveryLeft' => $mfa->unusedRecoveryCodes($staff),
            'pendingForMe' => StaffChangeRequest::query()->where('state', 'pending')->get()
                ->filter(fn ($r) => $changes->mayDecide($staff, $r))->count(),
        ]);
    }
}
