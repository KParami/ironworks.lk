<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Jobs\Models\ServiceRequest;
use App\Domain\Jobs\Services\RequestService;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Service requests (IW-032): what was asked, where (district/area only) and how many quotes. Moderators hide a request
 * that breaks the rules. Staff never see the private conversations between customers and providers.
 */
class RequestController extends Controller
{
    use HandlesDomainErrors;

    public const STATUSES = ['open', 'awarded', 'expired', 'cancelled', 'closed'];

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'open';
        $list = ServiceRequest::query()->with('category')->withCount('quotes')->where('status', $status)->latest()->paginate(50)->withQueryString();

        return view('admin.requests.index', ['requests' => $list, 'status' => $status, 'me' => Auth::guard('staff')->user(),
            'counts' => ServiceRequest::query()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status')]);
    }

    public function hide(Request $request, string $requestId, RequestService $requests): RedirectResponse
    {
        $data = $request->validate(['hide' => ['required', 'boolean'], 'reason' => ['required_if:hide,1', 'nullable', 'string', 'max:300']]);

        return $this->attempt(fn () => $requests->hide(Auth::guard('staff')->user(), $requestId, $data['hide'] ? $data['reason'] : null),
            __($data['hide'] ? 'admin.requests.hidden' : 'admin.requests.shown'));
    }
}
