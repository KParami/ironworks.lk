<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Staff\ChangeRequests\ChangeRequestService;
use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\MfaService;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Trust\Models\SafetyReport;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Admin home: counts that need attention, a 14-day activity chart and the staff member's own security state (IW-050s). */
class DashboardController extends Controller
{
    public function __invoke(MfaService $mfa, ChangeRequestService $changes): View
    {
        /** @var StaffUser $staff */
        $staff = Auth::guard('staff')->user();

        $can = fn (StaffPermission ...$any) => collect($any)->contains(fn (StaffPermission $p) => $staff->hasPermission($p));
        // Counts only — no personal data on the overview (IW-050s). Each number shows only for staff who can act on it.
        $kpis = array_values(array_filter([
            ['users', __('admin.kpi.users'), DB::table('users')->where('status', 'active')->count(), null, true],
            ['providers', __('admin.kpi.providers'), DB::table('actor_roles')->where('status', 'active')->whereIn('role', ['SERVICE_PROVIDER', 'MATERIAL_SUPPLIER', 'TOOL_RENTAL_PROVIDER', 'LABOUR_PROVIDER', 'PROPERTY_PROVIDER', 'EMPLOYER'])->distinct()->count('actor_id'), null, true],
            ['requests', __('admin.kpi.open_requests'), DB::table('service_requests')->where('status', 'open')->count(), $can(StaffPermission::ModerationAct, StaffPermission::SupportCases) ? route('admin.requests.index') : null, true],
            ['verification', __('admin.kpi.verification'), DB::table('verification_cases')->where('status', 'submitted')->count(), $can(StaffPermission::VerificationReview) ? route('admin.verification.index') : null, $can(StaffPermission::VerificationReview)],
            ['safety', __('admin.kpi.reports'), DB::table('safety_reports')->whereIn('status', SafetyReport::OPEN)->count(), route('admin.safety.index'), $can(StaffPermission::ModerationAct, StaffPermission::SupportCases)],
            ['support', __('admin.kpi.support'), DB::table('support_tickets')->where('status', 'open')->count(), route('admin.support.index'), $can(StaffPermission::SupportCases)],
            ['invoices', __('admin.kpi.unpaid'), DB::table('invoices')->where('status', 'issued')->count(), route('admin.billing.index'), $can(StaffPermission::FinancePrepare, StaffPermission::FinanceApprove)],
        ], fn ($k) => $k[4]));
        // New requests per day, last 14 days (Asia/Colombo).
        $from = now('Asia/Colombo')->startOfDay()->subDays(13);
        $perDay = DB::table('service_requests')->where('created_at', '>=', $from->copy()->utc())
            ->selectRaw("to_char((created_at AT TIME ZONE 'UTC') AT TIME ZONE 'Asia/Colombo', 'YYYY-MM-DD') AS d, count(*) AS n")->groupBy('d')->pluck('n', 'd');
        $days = [];
        for ($i = 0; $i < 14; $i++) {
            $d = $from->copy()->addDays($i);
            $days[] = ['label' => $d->format('j M'), 'n' => (int) ($perDay[$d->toDateString()] ?? 0)];
        }

        return view('admin.dashboard', [
            'kpis' => $kpis,
            'days' => $days,
            'staff' => $staff,
            'roles' => $staff->roles(),
            'recoveryLeft' => $mfa->unusedRecoveryCodes($staff),
            'pendingForMe' => StaffChangeRequest::query()->where('state', 'pending')->get()
                ->filter(fn ($r) => $changes->mayDecide($staff, $r))->count(),
        ]);
    }
}
