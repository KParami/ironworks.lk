<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Rentals\Models\RentalBooking;
use App\Domain\Rentals\Models\RentalCharge;
use App\Domain\Rentals\Models\RentalItem;
use App\Domain\Rentals\Services\RentalService;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Equipment rental oversight (IW-091): listed items (moderators hide rule-breaking ones with a reason), bookings by status,
 * and disputed charges for support. Staff never see serial numbers or the private messages of a booking.
 */
class RentalController extends Controller
{
    use HandlesDomainErrors;

    public const STATUSES = ['requested', 'confirmed', 'active', 'returned', 'completed', 'cancelled', 'expired', 'declined'];

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['items', 'bookings', 'disputes'], true) ? $request->query('tab') : 'items';
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'requested';

        return view('admin.rentals.index', [
            'tab' => $tab, 'status' => $status, 'me' => Auth::guard('staff')->user(),
            'items' => $tab === 'items' ? RentalItem::query()->with('category')->withCount('units')->latest('updated_at')->paginate(50)->withQueryString() : null,
            'bookings' => $tab === 'bookings' ? RentalBooking::query()->with('item')->where('status', $status)->latest()->paginate(50)->withQueryString() : null,
            'disputes' => $tab === 'disputes' ? RentalCharge::query()->where('status', 'disputed')->latest('updated_at')->paginate(50)->withQueryString() : null,
            'counts' => RentalBooking::query()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function hide(Request $request, string $itemId, RentalService $rentals): RedirectResponse
    {
        $data = $request->validate(['hide' => ['required', 'boolean'], 'reason' => ['required_if:hide,1', 'nullable', 'string', 'max:300']]);

        return $this->attempt(fn () => $rentals->hideItem(Auth::guard('staff')->user(), $itemId, $data['hide'] ? $data['reason'] : null),
            __($data['hide'] ? 'admin.rentals.hidden' : 'admin.rentals.shown'));
    }
}
