<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Providers\Models\ProviderProfile;
use App\Domain\Reviews\Models\Review;
use App\Domain\Reviews\Services\ReviewService;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Reviews (IW-041): hide a review that breaks the rules (abuse, personal data, fake) with a reason. Never edited, never sold. */
class ReviewController extends Controller
{
    use HandlesDomainErrors;

    public function index(): View
    {
        $list = Review::query()->latest()->paginate(50);
        $names = ProviderProfile::query()->whereIn('actor_id', $list->pluck('provider_actor_id'))->pluck('public_name', 'actor_id');

        return view('admin.reviews.index', ['reviews' => $list, 'names' => $names, 'me' => Auth::guard('staff')->user()]);
    }

    public function hide(Request $request, string $reviewId, ReviewService $reviews): RedirectResponse
    {
        $data = $request->validate(['hide' => ['required', 'boolean'], 'reason' => ['required_if:hide,1', 'nullable', 'string', 'max:300']]);

        return $this->attempt(fn () => $reviews->hide(Auth::guard('staff')->user(), $reviewId, $data['hide'] ? $data['reason'] : null),
            __($data['hide'] ? 'admin.reviews.hidden' : 'admin.reviews.shown'));
    }
}
