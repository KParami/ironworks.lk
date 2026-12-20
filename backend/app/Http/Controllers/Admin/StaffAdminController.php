<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Staff\ChangeRequests\ChangeRequestService;
use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffInviteService;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Staff\Support\StaffRole;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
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

    /** Add a staff member (IW-138): a proposal another security admin approves. */
    public function create(): View
    {
        $roles = array_map(fn (StaffRole $r) => ['value' => $r->value,
            'perms' => array_map(fn (StaffPermission $p) => $p->value, StaffPermission::forRole($r))], StaffRole::cases());
        /** @var StaffUser $me */
        $me = Auth::guard('staff')->user();

        return view('admin.staff.create', ['roles' => $roles, 'canSuper' => in_array(StaffRole::SuperAdmin->value, $me->roles(), true)]);
    }

    public function store(Request $request, ChangeRequestService $changes): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'roles' => ['required', 'array', 'min:1', 'max:12'], 'roles.*' => [Rule::enum(StaffRole::class)],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);
        /** @var StaffUser $maker */
        $maker = Auth::guard('staff')->user();
        try {
            $changes->propose($maker, 'staff.create', ['email' => $data['email'], 'name' => $data['name'], 'roles' => $data['roles']], $data['reason']);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['action' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('admin.staff.index')->with('status', __('admin.st_add_sent'));
    }

    /** One-time set-up link for a new staff member who has never signed in (shown once). */
    public function invite(string $staffId, StaffInviteService $invites): RedirectResponse
    {
        $target = StaffUser::query()->findOrFail($staffId);
        /** @var StaffUser $maker */
        $maker = Auth::guard('staff')->user();
        try {
            $token = $invites->issue($maker, $target);
        } catch (DomainException $e) {
            return back()->withErrors(['action' => __('errors.'.$e->errorCode)]);
        }

        return back()->with('invite_link', route('admin.welcome', $token))->with('status', __('admin.st_link_made'));
    }
}
