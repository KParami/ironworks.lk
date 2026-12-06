<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Staff\ChangeRequests\ChangeRequestService;
use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffRole;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Staff & Permissions (ADM-UI02). Role changes are proposals; another security admin approves them. */
class StaffAdminController extends Controller
{
    use HandlesDomainErrors;

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $staff = StaffUser::query()->with('roleAssignments')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'ilike', '%'.addcslashes($q, '%_\\').'%')->orWhere('email', 'ilike', '%'.addcslashes($q, '%_\\').'%')))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('admin.staff.index', ['staff' => $staff, 'q' => $q]);
    }

    public function show(string $staffId): View
    {
        $member = StaffUser::query()->with('roleAssignments')->findOrFail($staffId);
        $pending = StaffChangeRequest::query()->where('target_staff_id', $member->id)->where('state', StaffChangeRequest::PENDING)->latest()->get();

        return view('admin.staff.show', [
            'member' => $member,
            'roles' => $member->roles(),
            'allRoles' => array_column(StaffRole::cases(), 'value'),
            'pending' => $pending,
            'isSelf' => Auth::guard('staff')->id() === $member->id,
        ]);
    }

    public function proposeRoleChange(Request $request, string $staffId, ChangeRequestService $changes): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['grant', 'revoke'])],
            'role' => ['required', Rule::enum(StaffRole::class)],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);
        /** @var StaffUser $maker */
        $maker = Auth::guard('staff')->user();

        return $this->attempt(
            fn () => $changes->propose($maker, 'staff.role_change', ['action' => $data['action'], 'role' => $data['role'], 'staff_id' => $staffId], $data['reason']),
            __('admin.proposal_sent'),
        );
    }
}
