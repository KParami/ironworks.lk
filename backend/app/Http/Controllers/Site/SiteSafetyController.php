<?php

namespace App\Http\Controllers\Site;

use App\Domain\Config\Services\FeatureGate;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Rentals\Services\RentalPresenter;
use App\Domain\Trust\Models\ActorBlock;
use App\Domain\Trust\Services\SafetyService;
use App\Http\Controllers\Api\V1\SafetyController as ApiSafety;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Report and block on the website (IW-095w). Same service and rules as the API; shown only while `safety` is on. */
class SiteSafetyController extends Controller
{
    public function __construct(private readonly SafetyService $safety) {}

    private function on(): void
    {
        abort_unless(app(FeatureGate::class)->enabled('safety', 'customer'), 404);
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

    public function report(Request $request): RedirectResponse
    {
        $this->on();
        [$user, $actor] = $this->me($request);
        $d = $request->validate([
            ...ApiSafety::targetRules(),
            'reason' => ['required', Rule::in(SafetyService::REASONS)], 'details' => ['nullable', 'string', 'max:2000', 'not_regex:/[<>]/'],
            'include_messages' => ['nullable', 'boolean'],
        ]);
        $d['include_messages'] = $request->boolean('include_messages');
        try {
            $this->safety->report($user, $actor, $d);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['safety' => __('errors.'.$e->errorCode)]);
        }

        return back()->with('status', __('site.sf_thanks'));
    }

    public function block(Request $request, string $actorId): RedirectResponse
    {
        $this->on();
        [$user, $actor] = $this->me($request);
        try {
            $this->safety->block($user, $actor, $actorId);
        } catch (DomainException $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return back()->withErrors(['safety' => __('errors.'.$e->errorCode)]);
        }

        return back()->with('status', __('site.sf_blocked'));
    }

    /** Block the owner of a listing/profile or the other side of a conversation. */
    public function blockTarget(Request $request): RedirectResponse
    {
        $this->on();
        [$user, $actor] = $this->me($request);
        $d = $request->validate(ApiSafety::targetRules());
        try {
            $this->safety->blockTarget($user, $actor, $d['target_type'], $d['target_id'], $d['conversation_kind'] ?? null);
        } catch (DomainException $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return back()->withErrors(['safety' => __('errors.'.$e->errorCode)]);
        }

        return back()->with('status', __('site.sf_blocked'));
    }

    /** Unblocking works even while the module is off. */
    public function unblock(Request $request, string $actorId): RedirectResponse
    {
        [$user, $actor] = $this->me($request);
        $this->safety->unblock($user, $actor, $actorId);

        return redirect()->route('site.safety.blocks')->with('status', __('site.saved'));
    }

    public function blocks(Request $request): View
    {
        [$user, $actor] = $this->me($request);

        return view('site.safety.blocks', ['items' => $this->safety->blocks($user, $actor)->map(fn (ActorBlock $b) => [
            'actor_id' => $b->blocked_actor_id, 'name' => RentalPresenter::providerName($b->blocked_actor_id),
        ])->all()]);
    }
}
