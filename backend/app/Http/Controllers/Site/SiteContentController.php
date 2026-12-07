<?php

namespace App\Http\Controllers\Site;

use App\Domain\Content\Models\HelpArticle;
use App\Domain\Content\Models\LegalDocument;
use App\Domain\Content\Services\LegalService;
use App\Domain\Identity\Models\AuthSession;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Website legal pages, policy acceptance and help (IW-028/047). Texts are plain text, always escaped on output. */
class SiteContentController extends Controller
{
    public function __construct(private readonly LegalService $legal) {}

    public function legal(string $kind): View
    {
        $d = in_array($kind, LegalDocument::KINDS, true) ? $this->legal->current($kind) : null;
        abort_if($d === null, 404);

        return view('site.legal', ['doc' => $d->toPublic(App::getLocale()), 'all' => $this->legal->allCurrent()->map(fn (LegalDocument $x) => $x->toPublic(App::getLocale(), false))]);
    }

    public function help(Request $request): View
    {
        $audience = in_array($request->query('for'), ['customer', 'provider'], true) ? (string) $request->query('for') : null;
        $list = HelpArticle::query()->where('published', true)->when($audience !== null, fn ($q) => $q->whereIn('audience', ['all', $audience]))->orderBy('sort_order')->get();

        return view('site.help', ['articles' => $list->map(fn (HelpArticle $a) => $a->toPublic(App::getLocale())), 'audience' => $audience,
            'legal' => $this->legal->allCurrent()->map(fn (LegalDocument $x) => $x->toPublic(App::getLocale(), false))]);
    }

    public function pending(Request $request): View|RedirectResponse
    {
        $list = $this->legal->pending($this->session($request)->user);
        if ($list->isEmpty()) {
            return redirect()->route('site.account');
        }

        return view('site.policies', ['docs' => $list->map(fn (LegalDocument $d) => $d->toPublic(App::getLocale(), false))]);
    }

    public function accept(Request $request): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(LegalDocument::KINDS)], 'version' => ['required', 'integer', 'min:1']]);
        try {
            $this->legal->accept($this->session($request)->user, $data['kind'], (int) $data['version'], App::getLocale(), 'web');
        } catch (DomainException $e) {
            return redirect()->route('site.policies')->withErrors(['kind' => __('errors.'.$e->errorCode)]);
        }

        return redirect()->route('site.policies')->with('status', __('site.policy_accepted'));
    }

    private function session(Request $request): AuthSession
    {
        return $request->attributes->get(AuthSession::class);
    }
}
