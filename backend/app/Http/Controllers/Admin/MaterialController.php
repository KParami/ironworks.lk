<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Materials\Models\MaterialIssue;
use App\Domain\Materials\Models\MaterialOrder;
use App\Domain\Materials\Models\MaterialProduct;
use App\Domain\Materials\Services\MaterialService;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Building materials oversight (IW-093): products (hide with reason), orders by status, open problem reports. No private messages. */
class MaterialController extends Controller
{
    use HandlesDomainErrors;

    public const STATUSES = ['placed', 'confirmed', 'preparing', 'ready', 'dispatched', 'delivered', 'disputed', 'completed', 'cancelled', 'declined', 'expired'];

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['products', 'orders', 'issues'], true) ? $request->query('tab') : 'products';
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'placed';

        return view('admin.materials.index', [
            'tab' => $tab, 'status' => $status, 'me' => Auth::guard('staff')->user(),
            'products' => $tab === 'products' ? MaterialProduct::query()->with('category')->latest('updated_at')->paginate(50)->withQueryString() : null,
            'orders' => $tab === 'orders' ? MaterialOrder::query()->where('status', $status)->latest()->paginate(50)->withQueryString() : null,
            'issues' => $tab === 'issues' ? MaterialIssue::query()->where('status', 'open')->latest()->paginate(50)->withQueryString() : null,
            'counts' => MaterialOrder::query()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function hide(Request $request, string $productId, MaterialService $materials): RedirectResponse
    {
        $data = $request->validate(['hide' => ['required', 'boolean'], 'reason' => ['required_if:hide,1', 'nullable', 'string', 'max:300']]);

        return $this->attempt(fn () => $materials->hideProduct(Auth::guard('staff')->user(), $productId, $data['hide'] ? $data['reason'] : null),
            __($data['hide'] ? 'admin.rentals.hidden' : 'admin.rentals.shown'));
    }
}
