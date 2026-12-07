<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourMessage;
use App\Domain\Labour\Models\LabourOffer;
use App\Domain\Labour\Models\LabourRequest;
use App\Domain\Labour\Services\LabourPresenter;
use App\Domain\Labour\Services\LabourService;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;

/**
 * Labour supply on the website (IW-092w), customer side only: request workers, compare and accept offers, private
 * messages, review attendance days and see the timesheet. Same rules as the app (LabourService). Creating requests and
 * accepting offers need the labour module on for customers; provider tools stay in the app.
 * Every page shows only the signed-in person's own requests; anything else is 404.
 */
class SiteLabourController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    public function __construct(private readonly LabourService $labour, private readonly LabourPresenter $present) {}

    private function on(): void
    {
        abort_unless(app(FeatureGate::class)->enabled('labour', 'customer'), 404);
    }

    /** @return array{0: User, 1: Actor} */
    private function me(Request $request): array
    {
        /** @var ?AuthSession $s */
        $s = $request->attributes->get(AuthSession::class);
        $actor = $s?->user?->personalActor;
        abort_if($actor === null, 404);

        return [$s->user, $actor];
    }

    private function fail(DomainException $e): RedirectResponse
    {
        return back()->withInput()->withErrors(['form' => __('errors.'.$e->errorCode)]);
    }

    public function mine(Request $request): View
    {
        [$user, $actor] = $this->me($request);

        return view('site.labour.mine', ['items' => $this->labour->myRequests($user, $actor)->map(fn (LabourRequest $r) => $this->present->request($r, true))->all(),
            'canCreate' => app(FeatureGate::class)->enabled('labour', 'customer')]);
    }

    public function create(Request $request, CategoryService $categories): View
    {
        $this->on();
        $this->me($request);

        return view('site.labour.create', ['families' => $categories->tree(App::getLocale(), 'labour'), 'districts' => SriLankaGeo::DISTRICTS,
            'today' => today('Asia/Colombo')->toDateString()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->on();
        [$user, $actor] = $this->me($request);
        $d = $request->validate([
            'title' => ['required', 'string', 'min:5', 'max:120', self::TEXT], 'description' => ['required', 'string', 'min:10', 'max:3000', self::TEXT],
            'skill' => ['required', 'array', 'max:5'], 'skill.*' => ['nullable', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'quantity' => ['required', 'array', 'max:5'], 'quantity.*' => ['nullable', 'integer', 'min:1', 'max:50'],
            'district' => ['required', 'string', 'regex:/^LK-[0-9]{2}$/'], 'area' => ['nullable', 'string', 'max:60', self::TEXT],
            'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d'], 'hours' => ['required', 'string', 'max:40', self::TEXT],
            'facilities' => ['nullable', 'string', 'max:500', self::TEXT], 'safety' => ['nullable', 'string', 'max:500', self::TEXT],
            'budget_day_rate' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
        ]);
        $positions = [];
        foreach ($d['skill'] as $i => $skill) {
            if ($skill !== null && $skill !== '') {
                $positions[] = ['skill' => $skill, 'quantity' => (int) ($d['quantity'][$i] ?? 1)];
            }
        }
        if ($positions === []) {
            return back()->withInput()->withErrors(['form' => __('errors.labour.invalid_skill')]);
        }
        try {
            $r = $this->labour->createRequest($user, $actor, ['positions' => $positions, 'source_locale' => App::getLocale()] + $d);
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.labour.show', $r->id)->with('status', __('site.lab_posted'));
    }

    public function show(Request $request, string $requestId): View
    {
        [$user, $actor] = $this->me($request);
        try {
            $r = $this->labour->ownRequest($user, $actor, $requestId);
        } catch (DomainException) {
            abort(404);
        }
        $offers = $this->labour->offersFor($user, $actor, $r);
        $thread = $request->query('offer');
        $current = is_string($thread) ? $offers->firstWhere('id', $thread) : null;

        return view('site.labour.show', [
            'r' => $this->present->request($r, true),
            'offers' => $offers->map(fn (LabourOffer $o) => $this->present->offer($o))->all(),
            'thread' => $current === null ? null : $this->present->offer($current),
            'messages' => $current === null ? [] : $this->labour->messages($user, $actor, $current->id)->map(fn (LabourMessage $m) => $this->present->message($m, $actor->id))->all(),
        ]);
    }

    public function cancel(Request $request, string $requestId): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        try {
            $this->labour->cancelRequest($user, $actor, $requestId);
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.labour.show', $requestId)->with('status', __('site.saved'));
    }

    public function offer(Request $request, string $offerId, string $action): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        $o = LabourOffer::query()->find($offerId);
        $r = $o === null ? null : LabourRequest::query()->where('customer_actor_id', $actor->id)->find($o->request_id);
        abort_if($r === null, 404);
        try {
            if ($action === 'accept') {
                $this->on();
                $this->labour->acceptOffer($user, $actor, $offerId);
            } else {
                abort_unless(app(FeatureGate::class)->enabled('messaging', 'customer'), 404);
                $this->labour->send($user, $actor, $offerId, $request->validate(['body' => ['required', 'string', 'max:2000', self::TEXT]])['body']);

                return redirect()->route('site.labour.show', [$r->id, 'offer' => $offerId])->with('status', __('site.saved'));
            }
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.labour.work', $r->id)->with('status', __('site.lab_accepted'));
    }

    public function work(Request $request, string $requestId): View
    {
        [$user, $actor] = $this->me($request);
        try {
            [$r, $accepted, $assignments] = $this->labour->work($user, $actor, $requestId);
        } catch (DomainException) {
            abort(404);
        }
        abort_unless($r->customer_actor_id === $actor->id, 404);

        return view('site.labour.work', [
            'r' => $this->present->request($r, true),
            'offer' => $accepted === null ? null : $this->present->offer($accepted->load('workers.worker')),
            'assignments' => $assignments->map(fn (LabourAssignment $a) => $this->present->assignment($a))->all(),
            'sheet' => $this->labour->timesheet($assignments),
        ]);
    }

    public function review(Request $request, string $attendanceId, string $action): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        $d = $request->validate(['approve_overtime' => ['nullable', 'boolean'], 'note' => ['nullable', 'string', 'max:300', self::TEXT]]);
        try {
            $a = $this->labour->reviewAttendance($user, $actor, $attendanceId, $action === 'confirm', (bool) ($d['approve_overtime'] ?? false), $d['note'] ?? null);
        } catch (DomainException $e) {
            return $this->fail($e);
        }
        $requestId = LabourAssignment::query()->whereKey($a->assignment_id)->value('request_id');

        return redirect()->route('site.labour.work', $requestId)->with('status', __('site.saved'));
    }
}
