<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Rentals\Services\RentalPresenter;
use App\Domain\Trust\Models\SafetyReport;
use App\Domain\Trust\Services\SafetyService;
use App\Http\Controllers\Admin\Concerns\HandlesDomainErrors;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Report queue (IW-095, TRUST5-05, WH-07 reported scams). Urgent reasons first. Staff see the report, a short summary of
 * the target and how many open reports the same account has; private conversations are not shown here.
 */
class SafetyController extends Controller
{
    use HandlesDomainErrors;

    public const FILTERS = ['open', 'actioned', 'dismissed'];

    /** Human summary of the reported item (titles and names only; no contact details). */
    public static function summary(SafetyReport $r): string
    {
        if ($r->target_type === 'conversation') {
            return __('admin.safety.kind_'.explode(':', (string) $r->context)[0]);
        }
        [$class] = SafetyService::TARGETS[$r->target_type];
        $t = $class::query()->find($r->target_id);
        if ($t === null) {
            return '—';
        }

        return match ($r->target_type) {
            'actor' => RentalPresenter::providerName($t->getKey()),
            'review' => mb_substr((string) $t->getAttribute('body'), 0, 200),
            'provider_profile' => (string) $t->getAttribute('public_name'),
            default => (string) ($t->getAttribute('title') ?? $t->getAttribute('name') ?? ''),
        };
    }

    public function index(Request $request): View
    {
        $filter = in_array($request->query('status'), self::FILTERS, true) ? $request->query('status') : 'open';
        $q = SafetyReport::query();
        $filter === 'open' ? $q->whereIn('status', SafetyReport::OPEN)->orderByDesc('urgent')->orderBy('created_at') : $q->where('status', $filter)->latest('resolved_at');
        $page = $q->paginate(30)->withQueryString();
        $targets = collect($page->items())->pluck('target_actor_id')->filter()->unique()->values();

        return view('admin.safety.index', [
            'filter' => $filter, 'page' => $page, 'me' => Auth::guard('staff')->user(),
            'openCount' => SafetyReport::query()->whereIn('status', SafetyReport::OPEN)->count(),
            'perTarget' => SafetyReport::query()->whereIn('target_actor_id', $targets)->whereIn('status', SafetyReport::OPEN)
                ->selectRaw('target_actor_id, count(*) AS n')->groupBy('target_actor_id')->pluck('n', 'target_actor_id'),
        ]);
    }

    public function take(string $reportId, SafetyService $safety): RedirectResponse
    {
        return $this->attempt(fn () => $safety->take(Auth::guard('staff')->user(), $reportId), __('admin.safety.taken'));
    }

    public function resolve(Request $request, string $reportId, SafetyService $safety): RedirectResponse
    {
        $d = $request->validate(['outcome' => ['required', 'in:actioned,dismissed'], 'note' => ['required', 'string', 'max:1000']]);

        return $this->attempt(fn () => $safety->resolve(Auth::guard('staff')->user(), $reportId, $d['outcome'], $d['note']), __('admin.safety.resolved'));
    }
}
