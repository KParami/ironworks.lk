<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\MfaService;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** "My security" page: sensitive, so both routes sit behind step-up. */
class SecurityController extends Controller
{
    public function show(MfaService $mfa): View
    {
        /** @var StaffUser $staff */
        $staff = Auth::guard('staff')->user();

        return view('admin.security', ['recoveryLeft' => $mfa->unusedRecoveryCodes($staff)]);
    }

    public function regenerateRecoveryCodes(MfaService $mfa, AuditLog $audit): View
    {
        /** @var StaffUser $staff */
        $staff = Auth::guard('staff')->user();
        $codes = $mfa->replaceRecoveryCodes($staff);
        $audit->record('staff.recovery_codes_regenerated', $staff, $staff);

        return view('admin.auth.recovery-codes', ['codes' => $codes]);
    }
}
