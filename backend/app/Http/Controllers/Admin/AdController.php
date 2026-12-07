<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdPlacement;
use App\Domain\Ads\Services\AdDeliveryService;
use App\Domain\Ads\Services\AdService;
use App\Domain\Audit\Services\AuditLog;
use App\Domain\Files\Models\StoredFile;
use App\Domain\Staff\Models\StaffUser;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adverts (IW-071). content.publish reviews the content; finance.approve sets prices and approves free campaigns
 * (a different person from the reviewer); content.publish or moderation.act can stop a running advert at once.
 */
class AdController extends Controller
{
    use HandlesDomainErrors;

    public const FILTERS = ['submitted', 'awaiting_payment', 'paid', 'rejected', 'draft', 'cancelled'];

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), self::FILTERS, true) ? $request->query('status') : 'submitted';
        $list = AdCampaign::query()->with(['placement', 'actor.organization', 'actor.user.profile'])->where('status', $status)->oldest('submitted_at')->latest()->paginate(50)->withQueryString();

        return view('admin.ads.index', ['campaigns' => $list, 'status' => $status, 'me' => $this->me(),
            'counts' => AdCampaign::query()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status'),
            'placements' => AdPlacement::query()->orderBy('code')->get()]);
    }

    public function show(string $campaignId, AdDeliveryService $delivery): View
    {
        $c = AdCampaign::query()->with(['placement', 'actor.organization', 'actor.user.profile', 'invoice'])->find($campaignId) ?? abort(404);
        $file = $c->creative_file_id ? StoredFile::query()->find($c->creative_file_id) : null;

        return view('admin.ads.show', ['c' => $c, 'file' => $file, 'stats' => $delivery->totals($c->id), 'me' => $this->me()]);
    }

    /** The uploaded image (before approval) or the re-drawn one (after). Clean files only; never cached; audited. */
    public function creative(string $campaignId, AuditLog $audit): Response
    {
        $c = AdCampaign::query()->find($campaignId) ?? abort(404);
        $disk = Storage::disk((string) config('ironworks.files.disk'));
        if ($c->creative_key !== null) {
            $bytes = (string) $disk->get($c->creative_key);
            $mime = 'image/jpeg';
        } else {
            $file = $c->creative_file_id ? StoredFile::query()->find($c->creative_file_id) : null;
            if ($file === null || $file->state !== StoredFile::CLEAN || $file->storage_key === null) {
                abort(409);
            }
            $bytes = (string) $disk->get($file->storage_key);
            $mime = (string) $file->mime;
        }
        $audit->record('ad.creative_viewed', $this->me(), $c, []);

        return response($bytes, 200, ['Content-Type' => $mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    public function decide(Request $request, string $campaignId, AdService $ads): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,approve_free,reject'],
            'message' => ['required_if:decision,reject', 'nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return match ($data['decision']) {
            'reject' => $this->attempt(fn () => $ads->reject($this->me(), $campaignId, (string) $data['message']), __('admin.ads.rejected')),
            default => $this->attempt(fn () => $ads->approve($this->me(), $campaignId, $data['decision'] === 'approve_free', $data['note'] ?? null),
                __($data['decision'] === 'approve_free' ? 'admin.ads.approved_free_waiting' : 'admin.ads.approved')),
        };
    }

    public function approveFree(string $campaignId, AdService $ads): RedirectResponse
    {
        return $this->attempt(fn () => $ads->approveFree($this->me(), $campaignId), __('admin.ads.free_approved'));
    }

    public function pause(Request $request, string $campaignId, AdService $ads): RedirectResponse
    {
        $data = $request->validate(['paused' => ['required', 'boolean'], 'reason' => ['required_if:paused,1', 'nullable', 'string', 'max:300']]);

        return $this->attempt(fn () => $ads->staffPause($this->me(), $campaignId, (bool) $data['paused'], $data['reason'] ?? null),
            __($data['paused'] ? 'admin.ads.paused' : 'admin.ads.resumed'));
    }

    /** Price per day (OD-16) and on/off per placement. Empty price = not for sale. */
    public function placement(Request $request, string $placementId, AuditLog $audit): RedirectResponse
    {
        $data = $request->validate([
            'price_per_day' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'slots' => ['required', 'integer', 'min:1', 'max:20'],
            'active' => ['required', 'boolean'],
        ]);
        $p = AdPlacement::query()->find($placementId) ?? abort(404);
        $price = ($data['price_per_day'] ?? '') === '' ? null : Money::fromCents(Money::toCents((string) $data['price_per_day']));
        $before = ['price_per_day' => $p->price_per_day, 'slots' => $p->slots, 'active' => $p->active];
        $p->forceFill(['price_per_day' => $price, 'slots' => (int) $data['slots'], 'active' => (bool) $data['active']])->save();
        $audit->record('ad_placement.updated', $this->me(), $p, ['before' => $before, 'after' => ['price_per_day' => $price, 'slots' => $p->slots, 'active' => $p->active]]);

        return back()->with('status', __('admin.ads.placement_saved'));
    }

    private function me(): StaffUser
    {
        /** @var StaffUser $me */
        $me = Auth::guard('staff')->user();

        return $me;
    }
}
