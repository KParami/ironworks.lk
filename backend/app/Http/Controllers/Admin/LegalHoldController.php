<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Privacy\Models\LegalHold;
use App\Domain\Privacy\Services\LegalHoldService;
use App\Domain\Staff\Models\StaffUser;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Legal holds (PRIV-04). Shows IDs only — no personal details on this page. */
class LegalHoldController extends Controller
{
    use HandlesDomainErrors;

    public function index(): View
    {
        return view('admin.privacy.holds', [
            'active' => LegalHold::query()->with('creator')->active()->orderBy('review_by')->get(),
            'released' => LegalHold::query()->with('creator')->whereNotNull('released_at')->latest('released_at')->limit(20)->get(),
        ]);
    }

    public function store(Request $request, LegalHoldService $holds): RedirectResponse
    {
        $data = $request->validate([
            'subject_type' => ['required', Rule::in(['user', 'organization', 'file'])],
            'subject_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'review_by' => ['required', 'date_format:Y-m-d'],
        ]);

        return $this->attempt(fn () => $holds->place($this->me(), $data['subject_type'], $data['subject_id'], $data['reason'], Carbon::createFromFormat('Y-m-d', $data['review_by'])->endOfDay()), __('admin.privacy.placed'));
    }

    public function release(Request $request, string $holdId, LegalHoldService $holds): RedirectResponse
    {
        $note = (string) $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']])['note'];

        return $this->attempt(fn () => $holds->release($this->me(), $holdId, $note), __('admin.privacy.released'));
    }

    private function me(): StaffUser
    {
        /** @var StaffUser $me */
        $me = Auth::guard('staff')->user();

        return $me;
    }
}
