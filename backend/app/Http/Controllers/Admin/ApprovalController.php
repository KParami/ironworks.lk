<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Staff\ChangeRequests\ChangeRequestService;
use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffUser;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Approval queue (ADM-UI04): pending changes; the maker sees theirs but cannot approve them. */
class ApprovalController extends Controller
{
    use HandlesDomainErrors;

    public function index(ChangeRequestService $changes): View
    {
        /** @var StaffUser $me */
        $me = Auth::guard('staff')->user();
        $pending = StaffChangeRequest::query()->with(['maker', 'target'])->where('state', StaffChangeRequest::PENDING)->orderBy('created_at')->get()
            ->filter(fn (StaffChangeRequest $r) => $r->maker_staff_id === $me->id || $me->hasPermission($changes->handler($r->kind)->approvePermission()));
        $recent = StaffChangeRequest::query()->with(['maker', 'checker', 'target'])->where('state', '!=', StaffChangeRequest::PENDING)->latest('decided_at')->limit(20)->get();

        return view('admin.approvals.index', [
            'pending' => $pending,
            'recent' => $recent,
            'me' => $me,
            'mayDecide' => fn (StaffChangeRequest $r) => $changes->mayDecide($me, $r),
            'describe' => fn (StaffChangeRequest $r) => $changes->handler($r->kind)->describe($r),
            'detailUrl' => fn (StaffChangeRequest $r) => $changes->handler($r->kind)->detailUrl($r),
        ]);
    }

    public function approve(Request $request, string $requestId, ChangeRequestService $changes): RedirectResponse
    {
        $note = (string) ($request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? '');

        return $this->attempt(fn () => $changes->approve($this->me(), $requestId, $note !== '' ? $note : null), __('admin.approved'));
    }

    public function reject(Request $request, string $requestId, ChangeRequestService $changes): RedirectResponse
    {
        $note = (string) $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']])['note'];

        return $this->attempt(fn () => $changes->reject($this->me(), $requestId, $note), __('admin.rejected'));
    }

    public function cancel(string $requestId, ChangeRequestService $changes): RedirectResponse
    {
        return $this->attempt(fn () => $changes->cancel($this->me(), $requestId), __('admin.cancelled'));
    }

    private function me(): StaffUser
    {
        /** @var StaffUser $me */
        $me = Auth::guard('staff')->user();

        return $me;
    }
}
