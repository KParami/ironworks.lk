<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourAttendance;
use App\Domain\Labour\Models\LabourIncident;
use App\Domain\Labour\Models\LabourRequest;
use App\Domain\Labour\Services\LabourService;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Labour supply oversight (IW-092): requests by status (hide with reason) and disputed attendance days. No private messages, no worker contact. */
class LabourController extends Controller
{
    use HandlesDomainErrors;

    public const STATUSES = ['open', 'awarded', 'cancelled', 'expired'];

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['disputes', 'incidents'], true) ? $request->query('tab') : 'requests';
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'open';

        return view('admin.labour.index', [
            'tab' => $tab, 'status' => $status, 'me' => Auth::guard('staff')->user(),
            'requests' => $tab === 'requests' ? LabourRequest::query()->withCount('offers')->where('status', $status)->latest()->paginate(50)->withQueryString() : null,
            'disputes' => $tab === 'disputes' ? LabourAttendance::query()->where('review', 'disputed')->latest('updated_at')->paginate(50)->withQueryString() : null,
            'incidents' => $tab === 'incidents' ? LabourIncident::query()->latest('created_at')->paginate(50)->withQueryString() : null,
            'counts' => LabourRequest::query()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function hide(Request $request, string $requestId, LabourService $labour): RedirectResponse
    {
        $data = $request->validate(['hide' => ['required', 'boolean'], 'reason' => ['required_if:hide,1', 'nullable', 'string', 'max:300']]);

        return $this->attempt(fn () => $labour->hideRequest(Auth::guard('staff')->user(), $requestId, $data['hide'] ? $data['reason'] : null),
            __($data['hide'] ? 'admin.rentals.hidden' : 'admin.rentals.shown'));
    }

    public static function requestFor(LabourAttendance $a): ?LabourRequest
    {
        $as = LabourAssignment::query()->with('worker')->find($a->assignment_id);

        return $as === null ? null : LabourRequest::query()->find($as->request_id)?->setAttribute('worker_name', $as->worker->name);
    }
}
