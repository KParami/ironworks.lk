<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Providers\Models\ProviderProfile;
use App\Domain\Providers\Services\ProviderProfileService;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Provider public profiles (IW-030): see what is public and hide a profile with a reason (moderation.act). */
class ProviderController extends Controller
{
    use HandlesDomainErrors;

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $list = ProviderProfile::query()->with(['services.category', 'areas', 'actor'])
            ->when($q !== '', fn ($w) => $w->where('public_name', 'ILIKE', '%'.addcslashes($q, '%_\\').'%'))
            ->latest('updated_at')->paginate(50)->withQueryString();

        return view('admin.providers.index', ['profiles' => $list, 'q' => $q, 'me' => Auth::guard('staff')->user()]);
    }

    public function hide(Request $request, string $profileId, ProviderProfileService $profiles): RedirectResponse
    {
        $data = $request->validate(['hide' => ['required', 'boolean'], 'reason' => ['required_if:hide,1', 'nullable', 'string', 'max:300']]);

        return $this->attempt(fn () => $profiles->hide(Auth::guard('staff')->user(), $profileId, $data['hide'] ? $data['reason'] : null),
            __($data['hide'] ? 'admin.providers.hidden' : 'admin.providers.shown'));
    }
}
