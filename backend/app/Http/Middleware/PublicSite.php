<?php

namespace App\Http\Middleware;

use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Config\Services\ConfigService;
use App\Domain\Config\Services\FeatureGate;
use App\Domain\Content\Models\LegalDocument;
use App\Domain\Content\Services\LegalService;
use App\Domain\Content\Services\SeoService;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Portal\Support\PortalRoles;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public website (IW-050, SUR-01). Never served on the admin host. Chooses the language (?lang= is remembered for the
 * visit; otherwise the signed-in person's saved language; otherwise the browser's), resolves the website sign-in
 * (an auth session that the app can also sign out), shows maintenance when switched on, and sends a strict CSP.
 */
class PublicSite
{
    public const SESSION_KEY = 'site.auth_session_id';

    public const LOCALE_KEY = 'site.locale';

    public function __construct(private readonly TokenService $tokens, private readonly ConfigService $config) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (AdminSurface::isAdminHost($request)) {
            abort(404);
        }

        $session = $this->resolveSession($request);
        $user = $session?->user;

        $lang = strtolower((string) $request->query('lang', ''));
        if (in_array($lang, SetLocaleFromRequest::SUPPORTED, true)) {
            $request->session()->put(self::LOCALE_KEY, $lang);
        }
        $locale = $request->session()->get(self::LOCALE_KEY) ?? $user?->preferred_locale;
        if (in_array($locale, SetLocaleFromRequest::SUPPORTED, true)) {
            App::setLocale($locale);
        }

        $values = $this->config->effectiveValues();
        $nonce = base64_encode(random_bytes(16));
        // Footer legal links and the "please accept the updated terms" banner (IW-028).
        $legal = LegalDocument::query()->where('status', 'published')->orderBy('kind')->get(['id', 'kind', 'title', 'requires_acceptance']);
        $pendingPolicies = $user !== null && $legal->where('requires_acceptance', true)->isNotEmpty()
            && app(LegalService::class)->pending($user)->isNotEmpty();
        View::share(['cspNonce' => $nonce, 'siteUser' => $user, 'site' => $values, 'siteLegal' => $legal, 'sitePendingPolicies' => $pendingPolicies,
            'siteRentals' => app(FeatureGate::class)->enabled('rentals', 'customer'),
            'siteMaterials' => app(FeatureGate::class)->enabled('materials', 'customer'),
            'siteLabour' => app(FeatureGate::class)->enabled('labour', 'customer'),
            'siteProperty' => app(FeatureGate::class)->enabled('property', 'customer'),
            'siteLease' => app(FeatureGate::class)->enabled('lease', 'customer'),
            'siteJobs' => app(FeatureGate::class)->enabled('employment', 'customer'),
            'siteSafety' => app(FeatureGate::class)->enabled('safety', 'customer'),
            // Mega menu (IW-050v): only the main service families, each with its first few services (cached catalogue).
            'siteMega' => array_map(fn (array $f) => ['code' => $f['code'], 'title' => $f['title'], 'count' => count($f['children']),
                'children' => array_slice($f['children'], 0, 5)], app(CategoryService::class)->tree(App::getLocale(), 'service_request')),
            // Seller portal link (IW-051a): only for people with a profile that can open it.
            'sitePortal' => $user !== null && PortalRoles::actorsFor($user)->isNotEmpty()]);
        $request->attributes->set(AuthSession::class, $session);
        // Search engines (IW-103): canonical/hreflang only on indexable pages; every other page says noindex.
        $seo = app(SeoService::class);
        $robots = $seo->robots($request);
        View::share('siteSeo', ['robots' => $robots] + ($robots === 'index' ? $seo->links($request) : []));

        if ($values['maintenance.enabled'] && ! $request->routeIs('site.sign-out')) {
            $response = response()->view('site.maintenance', [], 503)->header('Retry-After', '600');
        } else {
            $response = $next($request);
        }

        $response->headers->set('Content-Security-Policy', "default-src 'none'; script-src 'nonce-{$nonce}'; style-src 'nonce-{$nonce}'; font-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        $response->headers->set('Content-Language', App::getLocale());
        if ($robots !== 'index' || $response->getStatusCode() !== 200) {
            $response->headers->set('X-Robots-Tag', $robots === 'index' ? 'noindex, nofollow' : $robots);
        }
        if ($user !== null) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    /** The website session, or null. Ends it when it was signed out elsewhere, idle too long, too old, or the account is closed. */
    private function resolveSession(Request $request): ?AuthSession
    {
        $id = $request->session()->get(self::SESSION_KEY);
        if (! is_string($id)) {
            return null;
        }
        $s = AuthSession::with('user')->find($id);
        $cfg = config('ironworks.web');
        $valid = $s !== null && ! $s->isRevoked() && $this->tokens->userMaySignIn($s->user)
            && $s->created_at->gt(now()->subDays((int) $cfg['absolute_days']))
            && ($s->last_seen_at === null || $s->last_seen_at->gt(now()->subDays((int) $cfg['idle_days'])));
        if (! $valid) {
            if ($s !== null && ! $s->isRevoked()) {
                $this->tokens->revokeSession($s, 'web_expired');
            }
            $request->session()->forget(self::SESSION_KEY);

            return null;
        }
        if ($s->last_seen_at === null || $s->last_seen_at->lt(now()->subMinutes(5))) {
            $s->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $s;
    }
}
