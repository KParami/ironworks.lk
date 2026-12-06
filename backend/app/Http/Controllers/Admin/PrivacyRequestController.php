<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Privacy\Models\PrivacyRequest;
use App\Domain\Privacy\Services\PrivacyRequestService;
use App\Domain\Staff\Models\StaffUser;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Privacy request desk (PRIV-03). privacy.manage only. The list shows type, status and due date;
 * the request text and the masked phone (for the identity check) appear only on the request page.
 */
class PrivacyRequestController extends Controller
{
    use HandlesDomainErrors;

    public function index(Request $request): View
    {
        $open = $request->query('view') !== 'closed';
        $q = PrivacyRequest::query()->with('assignee');
        $open ? $q->open()->orderBy('due_at') : $q->whereNotIn('status', PrivacyRequest::OPEN)->latest('closed_at');

        return view('admin.privacy.requests', ['requests' => $q->paginate(30)->withQueryString(), 'open' => $open]);
    }

    public function show(string $requestId): View
    {
        $req = PrivacyRequest::query()->with(['user', 'assignee'])->find($requestId) ?? abort(404);

        return view('admin.privacy.request', ['req' => $req, 'me' => $this->me()]);
    }

    public function take(string $requestId, PrivacyRequestService $requests): RedirectResponse
    {
        return $this->attempt(fn () => $requests->take($this->me(), $requestId), __('admin.privacy_requests.taken'));
    }

    public function close(Request $request, string $requestId, PrivacyRequestService $requests): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::in(['completed', 'rejected'])],
            'note' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        return $this->attempt(fn () => $requests->close($this->me(), $requestId, $data['outcome'], $data['note']), __('admin.privacy_requests.closed'));
    }

    private function me(): StaffUser
    {
        /** @var StaffUser $me */
        $me = Auth::guard('staff')->user();

        return $me;
    }
}
