<?php

namespace App\Http\Controllers\Site;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Services\AdDeliveryService;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccountService;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Identity\Services\OtpService;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Notifications\Services\ContactService;
use App\Domain\Providers\Services\DirectoryService;
use App\Http\Controllers\Controller;
use App\Http\Middleware\PublicSite;
use App\Support\Api\DomainException;
use App\Support\GuestPreview;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Public website, first part (IW-050): home page in en/si/ta, sign-in with an SMS code for people who do not use the
 * app, and a small account page. Same rules as the app: the code check, limits and account states come from the
 * identity services; the website gets a server-side session instead of tokens.
 */
class SiteController extends Controller
{
    private const CHALLENGE_KEY = 'site.otp_challenge';

    private const PHONE_KEY = 'site.otp_phone';

    public function home(Request $request, AdDeliveryService $ads): View
    {
        $served = $ads->serve('home_banner_web', null, App::getLocale());
        // Count a view once per visitor per day (same de-duplication as the app; no personal data kept).
        foreach ($served as $ad) {
            $ads->record($ad['campaign_id'], 'impression', $request->ip().'|'.substr((string) $request->userAgent(), 0, 200));
        }

        // Popular services: the first services of each family, in the reader's language (real catalogue, nothing invented).
        $popular = collect(app(CategoryService::class)->tree(App::getLocale(), 'service_request'))
            ->flatMap(fn (array $f) => array_slice($f['children'], 0, 2))->take(14)->values()->all();

        return view('site.home', ['ads' => $served, 'popular' => $popular, 'districts' => SriLankaGeo::DISTRICTS]);
    }

    /** All service categories in the chosen language (IW-024, SUR-01). */
    public function services(CategoryService $categories): View
    {
        // Only the service families here (IW-050v); materials, machines, workers, places and jobs have their own sections.
        return view('site.services', ['families' => $categories->tree(App::getLocale(), 'service_request')]);
    }

    /** Provider directory (IW-031): listed profiles, public fields only, in the chosen language. */
    public function providers(Request $request, DirectoryService $directory, CategoryService $categories): View
    {
        $data = $request->validate([
            'category' => ['nullable', 'string', 'regex:/^[A-Z](\.[0-9]{2})?$/'],
            'district' => ['nullable', 'string', 'regex:/^LK-[0-9]{2}$/'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $page = $directory->search($data['category'] ?? null, $data['district'] ?? null, $data['q'] ?? null)->withQueryString();
        $locale = App::getLocale();

        [$items, $preview] = GuestPreview::cut($request, collect($page->items())->map(fn ($p) => $directory->toPublic($p, $locale))->all(), $page);

        return view('site.providers', [
            'page' => $page, 'items' => $items, 'preview' => $preview,
            'families' => $categories->tree($locale, 'service_request'), 'districts' => SriLankaGeo::DISTRICTS, 'filters' => $data,
        ]);
    }

    public function provider(string $providerId, DirectoryService $directory): View
    {
        $p = $directory->find($providerId) ?? abort(404);

        return view('site.provider', ['p' => $directory->toPublic($p, App::getLocale()) + ['reviews' => $directory->reviews($p)], 'ownerActorId' => $p->actor_id]);
    }

    /** Advert click: counted, then sent on to the advertiser's https link. Only live campaigns; nothing else redirects. */
    public function adClick(Request $request, string $campaignId, AdDeliveryService $ads): RedirectResponse
    {
        $c = AdCampaign::query()->live()->find($campaignId);
        if ($c === null || $c->link_url === null || ! str_starts_with($c->link_url, 'https://')) {
            return redirect()->route('site.home');
        }
        $ads->record($c->id, 'click', $request->ip().'|'.substr((string) $request->userAgent(), 0, 200));

        return redirect()->away($c->link_url);
    }

    public function signIn(Request $request): View|RedirectResponse
    {
        if ($this->current($request) !== null) {
            return redirect()->route('site.home');
        }

        return view('site.sign-in');
    }

    public function requestCode(Request $request, OtpService $otp): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        try {
            $res = $otp->request($data['phone'], App::getLocale(), $request->ip());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['phone' => __('errors.'.$e->errorCode)]);
        } catch (ThrottleRequestsException) {
            return back()->withInput()->withErrors(['phone' => __('errors.rate_limited')]);
        }
        $request->session()->put(self::CHALLENGE_KEY, $res['challenge_id']);
        $request->session()->put(self::PHONE_KEY, $data['phone']);

        return redirect()->route('site.sign-in.code');
    }

    public function codeForm(Request $request): View|RedirectResponse
    {
        if (! is_string($request->session()->get(self::CHALLENGE_KEY))) {
            return redirect()->route('site.sign-in');
        }

        return view('site.sign-in-code', ['phone' => (string) $request->session()->get(self::PHONE_KEY)]);
    }

    public function verify(Request $request, OtpService $otp): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']]);
        $challenge = $request->session()->get(self::CHALLENGE_KEY);
        if (! is_string($challenge)) {
            return redirect()->route('site.sign-in');
        }
        try {
            $res = $otp->verifyForWeb($challenge, $data['code'], App::getLocale(), $request->ip());
        } catch (DomainException $e) {
            return back()->withErrors(['code' => __('errors.'.$e->errorCode)]);
        }
        // New session ID after sign-in (no session fixation); the code can never be used twice.
        $request->session()->regenerate();
        $request->session()->forget([self::CHALLENGE_KEY, self::PHONE_KEY]);
        $request->session()->put(PublicSite::SESSION_KEY, $res['session']->id);
        if ($request->session()->get(PublicSite::LOCALE_KEY) === null) {
            $request->session()->put(PublicSite::LOCALE_KEY, $res['user']->preferred_locale);
        }

        // Home first (IW-147): the marketplace, not the account menus. My account is in the top-right menu.
        return redirect()->intended(route('site.home'));
    }

    public function account(Request $request, ActorAccess $access): View
    {
        $user = $this->current($request)->user;

        // Dashboard counters (IW-050v): only the person's own records, counted on their personal profile.
        $me = $user->personalActor->id;
        $count = fn (string $table, string $column) => DB::table($table)->where($column, $me)->count();
        $stats = [
            'requests' => $count('service_requests', 'customer_actor_id'),
            'rentals' => $count('rental_bookings', 'customer_actor_id'),
            'orders' => $count('material_orders', 'customer_actor_id'),
            'rfqs' => $count('material_rfqs', 'customer_actor_id'),
            'labour' => $count('labour_requests', 'customer_actor_id'),
            'places' => $count('property_inquiries', 'seeker_actor_id'),
            'saved' => $count('property_favorites', 'actor_id'),
            'jobs' => $count('job_applications', 'worker_actor_id'),
        ];

        return view('site.account', ['user' => $user->load('profile'), 'actors' => $access->actorsFor($user)->load('organization'), 'stats' => $stats]);
    }

    /** Email for notifications (IW-106): starts the link check, or removes it. */
    public function accountEmail(Request $request, ContactService $contact): RedirectResponse
    {
        $user = $this->current($request)->user;
        $d = $request->validate(['email' => ['nullable', 'string', 'max:190', 'email:rfc']]);
        $contact->setEmail($user, ($d['email'] ?? '') === '' ? null : $d['email']);

        return redirect()->route('site.account')->with('status', ($d['email'] ?? '') === '' ? __('site.email_removed') : __('site.email_check_inbox'));
    }

    public function accountChannels(Request $request, ContactService $contact): RedirectResponse
    {
        $contact->setChannels($this->current($request)->user, ['sms' => $request->boolean('sms'), 'email' => $request->boolean('email')]);

        return redirect()->route('site.account')->with('status', __('site.saved'));
    }

    /** The link from the check email. Works signed in or not: the link itself is the proof. */
    public function verifyEmail(Request $request, ContactService $contact): View
    {
        try {
            $contact->verify((string) $request->query('token', ''));
            $ok = true;
            $message = __('site.email_verified');
        } catch (DomainException $e) {
            $ok = false;
            $message = __('errors.'.$e->errorCode);
        }

        return view('site.email_result', ['ok' => $ok, 'message' => $message]);
    }

    /** One-click "stop these emails" from a notification email (signed link, 60 days). */
    public function stopEmail(string $userId, ContactService $contact): View
    {
        $user = User::query()->findOrFail($userId);
        $contact->setChannels($user, ['email' => false]);

        return view('site.email_result', ['ok' => true, 'message' => __('site.email_stopped')]);
    }

    public function updateAccount(Request $request, AccountService $accounts): RedirectResponse
    {
        $user = $this->current($request)->user;
        $data = $request->validate([
            'display_name' => ['nullable', 'string', 'min:2', 'max:80', 'not_regex:/[<>]/'],
            'preferred_locale' => ['required', 'in:en,si,ta'],
        ]);
        if (! $user->isActive()) {
            return back()->withErrors(['display_name' => __('errors.'.$user->inactiveErrorCode())]);
        }
        if (($data['display_name'] ?? '') !== '') {
            $accounts->setDisplayName($user, $data['display_name']);
        }
        $accounts->setPreferredLocale($user, $data['preferred_locale']);
        $request->session()->put(PublicSite::LOCALE_KEY, $data['preferred_locale']);
        App::setLocale($data['preferred_locale']);

        return redirect()->route('site.account')->with('status', __('site.saved'));
    }

    public function signOut(Request $request, TokenService $tokens): RedirectResponse
    {
        $session = $this->current($request);
        if ($session !== null) {
            $tokens->revokeSession($session, 'logout');
        }
        $locale = $request->session()->get(PublicSite::LOCALE_KEY);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if (is_string($locale)) {
            $request->session()->put(PublicSite::LOCALE_KEY, $locale);
        }

        return redirect()->route('site.home')->with('status', __('site.signed_out'));
    }

    private function current(Request $request): ?AuthSession
    {
        $s = $request->attributes->get(AuthSession::class);

        return $s instanceof AuthSession ? $s : null;
    }
}
