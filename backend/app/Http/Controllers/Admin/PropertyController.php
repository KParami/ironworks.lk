<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Property\Models\PropertyLease;
use App\Domain\Property\Models\PropertyListing;
use App\Domain\Property\Services\PropertyPresenter;
use App\Domain\Property\Services\PropertyService;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Property moderation (IW-081, WH-07): listings by status; approve, request changes, reject, pause, unpause with a note.
 * Staff see the public shape only — never the exact address, map point or inquiry messages — and cannot edit the owner's
 * terms or declare ownership legally valid.
 */
class PropertyController extends Controller
{
    use HandlesDomainErrors;

    public const STATUSES = ['submitted', 'published', 'paused', 'changes_requested', 'rejected', 'expired', 'withdrawn', 'draft'];

    public function index(Request $request, PropertyPresenter $present): View
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'submitted';
        $page = PropertyListing::query()->where('status', $status)->orderBy($status === 'submitted' ? 'submitted_at' : 'updated_at', $status === 'submitted' ? 'asc' : 'desc')
            ->paginate(30)->withQueryString();

        return view('admin.property.index', [
            'status' => $status, 'me' => Auth::guard('staff')->user(), 'page' => $page,
            'items' => collect($page->items())->map(fn (PropertyListing $l) => $present->listing($l) + ['status' => $l->status, 'staff_note' => $l->staff_note])->all(),
            'counts' => PropertyListing::query()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    /** Lease records by status (read-only). Staff see dates, parties and status — not the lease records' text, and cannot change terms. */
    public function leases(Request $request): View
    {
        $statuses = ['accepted', 'confirmed', 'active', 'disputed', 'ended', 'declined', 'cancelled'];
        $status = in_array($request->query('status'), $statuses, true) ? $request->query('status') : 'disputed';

        return view('admin.property.leases', [
            'status' => $status, 'statuses' => $statuses,
            'page' => PropertyLease::query()->with('listing')->where('status', $status)->latest()->paginate(30)->withQueryString(),
            'counts' => PropertyLease::query()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function moderate(Request $request, string $listingId, string $action, PropertyService $property): RedirectResponse
    {
        $d = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return $this->attempt(fn () => $property->moderate(Auth::guard('staff')->user(), $listingId, $action, $d['note'] ?? null), __('admin.property.done'));
    }
}
