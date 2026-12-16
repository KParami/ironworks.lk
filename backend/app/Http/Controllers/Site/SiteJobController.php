<?php

namespace App\Http\Controllers\Site;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Employment\Models\JobApplication;
use App\Domain\Employment\Models\JobMessage;
use App\Domain\Employment\Models\JobVacancy;
use App\Domain\Employment\Services\EmploymentPresenter;
use App\Domain\Employment\Services\EmploymentService;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\RoleService;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use App\Support\GuestPreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Employment on the website (IW-094w), worker side: public vacancy board (district/town only), then — signed in —
 * a private worker profile, applying with field-by-field sharing, and the worker's applications. Employer tools stay
 * in the app. Same service and rules as the API.
 */
class SiteJobController extends Controller
{
    private const TEXT = 'not_regex:/[<>]/';

    private const TYPES = ['full_time', 'part_time', 'contract', 'temporary'];

    public function __construct(private readonly EmploymentService $jobs, private readonly EmploymentPresenter $present) {}

    private function on(): void
    {
        abort_unless(app(FeatureGate::class)->enabled('employment', 'customer'), 404);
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

    /** @return list<array{code: string, title: string}> */
    private function skills(CategoryService $categories): array
    {
        $out = [];
        foreach ($categories->tree(App::getLocale(), 'labour') as $f) {
            foreach ($f['children'] as $c) {
                $out[] = ['code' => $c['code'], 'title' => $c['title']];
            }
        }

        return $out;
    }

    private function isWorker(Actor $actor): bool
    {
        return $actor->roles()->where('role', Role::Worker->value)->where('status', ActorRole::STATUS_ACTIVE)->exists();
    }

    public function index(Request $request, CategoryService $categories): View
    {
        $this->on();
        $f = $request->validate([
            'district' => ['nullable', Rule::in(array_keys(SriLankaGeo::DISTRICTS))], 'skill' => ['nullable', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'employment_type' => ['nullable', Rule::in(self::TYPES)], 'q' => ['nullable', 'string', 'max:80'], 'page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $page = $this->jobs->search($f)->withQueryString();

        [$items, $preview] = GuestPreview::cut($request, collect($page->items())->map(fn (JobVacancy $v) => $this->present->vacancy($v))->all(), $page);

        return view('site.jobs.index', [
            'filters' => $f, 'page' => $page, 'items' => $items, 'preview' => $preview,
            'skills' => $this->skills($categories), 'districts' => SriLankaGeo::DISTRICTS, 'types' => self::TYPES,
        ]);
    }

    public function show(Request $request, string $vacancyId): View
    {
        $this->on();
        try {
            $v = $this->jobs->publicVacancy($vacancyId);
        } catch (DomainException) {
            abort(404);
        }
        $user = $request->attributes->get(AuthSession::class)?->user;
        $actor = $user?->personalActor;
        $profile = $actor !== null && $this->isWorker($actor) ? $this->jobs->profile($user, $actor) : null;

        return view('site.jobs.show', ['v' => $this->present->vacancy($v), 'signedIn' => $user !== null, 'profile' => $this->present->profile($profile),
            'shareable' => EmploymentService::SHAREABLE]);
    }

    public function apply(Request $request, string $vacancyId): RedirectResponse
    {
        $this->on();
        [$user, $actor] = $this->me($request);
        $d = $request->validate(['share' => ['nullable', 'array'], 'share.*' => [Rule::in(EmploymentService::SHAREABLE)], 'note' => ['nullable', 'string', 'max:2000', self::TEXT]]);
        try {
            $a = $this->jobs->apply($user, $actor, $vacancyId, $d['share'] ?? [], $d['note'] ?? null);
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.jobs.application', $a->id)->with('status', __('site.jb_sent'));
    }

    public function profile(Request $request, CategoryService $categories): View
    {
        $this->on();
        [$user, $actor] = $this->me($request);
        $worker = $this->isWorker($actor);

        return view('site.jobs.profile', [
            'worker' => $worker, 'profile' => $worker ? $this->present->profile($this->jobs->profile($user, $actor)) : null,
            'skills' => $this->skills($categories), 'districts' => SriLankaGeo::DISTRICTS, 'types' => self::TYPES,
        ]);
    }

    public function saveProfile(Request $request, RoleService $roles): RedirectResponse
    {
        $this->on();
        [$user, $actor] = $this->me($request);
        if ($request->boolean('become_worker')) {
            // WORKER is a person-only role that is active at once (no verification).
            try {
                $roles->activate($user, $actor, Role::Worker);
            } catch (DomainException $e) {
                return $this->fail($e);
            }

            return redirect()->route('site.jobs.profile');
        }
        $d = $request->validate([
            'headline' => ['required', 'string', 'min:3', 'max:120', self::TEXT], 'skills' => ['nullable', 'array', 'max:15'], 'skills.*' => ['string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:60'], 'qualifications' => ['nullable', 'string', 'max:1000', self::TEXT],
            'languages' => ['nullable', 'array', 'max:3'], 'languages.*' => [Rule::in(['en', 'si', 'ta'])], 'available_from' => ['nullable', 'date_format:Y-m-d'],
            'districts' => ['nullable', 'array', 'max:25'], 'districts.*' => [Rule::in(array_keys(SriLankaGeo::DISTRICTS))],
            'job_types' => ['nullable', 'array', 'max:4'], 'job_types.*' => [Rule::in(self::TYPES)],
            'about' => ['nullable', 'string', 'max:1000', self::TEXT], 'alerts' => ['nullable', 'boolean'],
        ]);
        $d['alerts'] = $request->boolean('alerts');
        try {
            $this->jobs->saveProfile($user, $actor, $d);
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.jobs.profile')->with('status', __('site.saved'));
    }

    public function mine(Request $request): View
    {
        [$user, $actor] = $this->me($request);

        return view('site.jobs.mine', ['items' => $this->jobs->myApplications($user, $actor)->map(fn (JobApplication $a) => $this->present->application($a, 'worker'))->all()]);
    }

    public function application(Request $request, string $applicationId): View
    {
        [$user, $actor] = $this->me($request);
        try {
            [$a, $side] = $this->jobs->application($user, $actor, $applicationId);
            $messages = $this->jobs->messages($user, $actor, $applicationId);
        } catch (DomainException) {
            abort(404);
        }
        abort_unless($side === 'worker', 404);

        return view('site.jobs.application', [
            'a' => $this->present->application($a, $side),
            'messages' => $messages->map(fn (JobMessage $m) => $this->present->message($m, $actor->id))->all(),
        ]);
    }

    /** withdraw | accept | decline | message (worker side only; employer actions are in the app). */
    public function act(Request $request, string $applicationId, string $action): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        try {
            [, $side] = $this->jobs->application($user, $actor, $applicationId);
        } catch (DomainException) {
            abort(404);
        }
        abort_unless($side === 'worker', 404);
        try {
            if ($action === 'message') {
                $this->jobs->send($user, $actor, $applicationId, $request->validate(['body' => ['required', 'string', 'max:2000', self::TEXT]])['body']);
            } else {
                $this->jobs->move($user, $actor, $applicationId, $action, null);
            }
        } catch (DomainException $e) {
            return $this->fail($e);
        }

        return redirect()->route('site.jobs.application', $applicationId)->with('status', __('site.saved'));
    }
}
