<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\MfaService;
use App\Domain\Staff\Services\StaffAuthService;
use App\Domain\Staff\Support\Totp;
use App\Http\Controllers\Controller;
use App\Http\Middleware\StaffAuthenticate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Admin console sign-in: password (first factor) → TOTP or recovery code (second factor).
 * The staff guard is logged in only after the second factor (SEC-01, T-22, ADR-015).
 */
class StaffAuthController extends Controller
{
    private const MAX_CODE_TRIES = 5;

    public function __construct(private readonly StaffAuthService $auth, private readonly MfaService $mfa, private readonly AuditLog $audit) {}

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::guard('staff')->check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $staff = $this->auth->checkPassword($data['email'], $data['password'], (string) $request->ip());
        if ($staff === null) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __('admin.login_failed')]);
        }
        if (! $staff->hasMfa() && ! $this->mfa->canEnrol($staff)) {
            $this->audit->record('staff.login_failed', null, $staff, ['reason' => 'mfa_enrolment_expired']);

            return back()->withInput($request->only('email'))->withErrors(['email' => __('admin.login_failed')]);
        }

        $request->session()->regenerate();
        $request->session()->put(['staff.pending_id' => $staff->id, 'staff.pending_at' => now()->getTimestamp(), 'staff.pending_tries' => 0]);

        return redirect()->route($staff->hasMfa() ? 'admin.mfa' : 'admin.mfa.setup');
    }

    public function showSetup(Request $request): View|RedirectResponse
    {
        $staff = $this->pending($request);
        if ($staff === null || ! $this->mfa->canEnrol($staff)) {
            return $this->restart($request);
        }
        $secret = $this->mfa->pendingSecret($staff);

        return view('admin.auth.mfa-setup', [
            'secretGroups' => str_split($secret, 4),
            'uri' => Totp::provisioningUri((string) config('ironworks.staff.issuer'), $staff->email, $secret),
        ]);
    }

    public function confirmSetup(Request $request): View|RedirectResponse
    {
        $staff = $this->pending($request);
        if ($staff === null || ! $this->mfa->canEnrol($staff)) {
            return $this->restart($request);
        }
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        $codes = $this->mfa->confirmEnrolment($staff, $code);
        if ($codes === null) {
            return $this->wrongCode($request, $staff, 'admin.mfa.setup');
        }
        $this->audit->record('staff.mfa_enrolled', $staff, $staff);
        $this->completeLogin($request, $staff, 'totp_enrolment');

        return view('admin.auth.recovery-codes', ['codes' => $codes]);
    }

    public function showChallenge(Request $request): View|RedirectResponse
    {
        $staff = $this->pending($request);
        if ($staff === null || ! $staff->hasMfa()) {
            return $this->restart($request);
        }

        return view('admin.auth.mfa-challenge');
    }

    public function challenge(Request $request): RedirectResponse
    {
        $staff = $this->pending($request);
        if ($staff === null || ! $staff->hasMfa()) {
            return $this->restart($request);
        }
        $code = trim((string) $request->validate(['code' => ['required', 'string', 'max:20']])['code']);
        $ok = str_contains($code, '-') ? $this->mfa->useRecoveryCode($staff, $code) : $this->mfa->verifyCode($staff, $code);
        if (! $ok) {
            return $this->wrongCode($request, $staff, 'admin.mfa');
        }
        if (str_contains($code, '-')) {
            $this->audit->record('staff.recovery_code_used', $staff, $staff, ['remaining' => $this->mfa->unusedRecoveryCodes($staff)]);
        }
        $this->completeLogin($request, $staff, str_contains($code, '-') ? 'recovery_code' : 'totp');

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $staff = Auth::guard('staff')->user();
        if ($staff instanceof StaffUser) {
            $this->audit->record('staff.logout', $staff, $staff);
        }
        StaffAuthenticate::signOut($request);

        return redirect()->route('admin.login')->with('status', __('admin.signed_out'));
    }

    public function showStepUp(): View
    {
        return view('admin.auth.step-up');
    }

    public function stepUp(Request $request): RedirectResponse
    {
        /** @var StaffUser $staff */
        $staff = Auth::guard('staff')->user();
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        if (! $this->mfa->verifyCode($staff, $code)) {
            $this->auth->recordFailedSecondFactor($staff, 'step_up');

            return back()->withErrors(['code' => __('admin.code_wrong')]);
        }
        $request->session()->put('staff.step_up_at', now()->getTimestamp());
        $this->audit->record('staff.step_up', $staff, $staff);

        return redirect()->intended(route('admin.dashboard'));
    }

    private function pending(Request $request): ?StaffUser
    {
        $id = $request->session()->get('staff.pending_id');
        $at = (int) $request->session()->get('staff.pending_at', 0);
        if (! is_string($id) || now()->getTimestamp() - $at > (int) config('ironworks.staff.pending_minutes') * 60) {
            return null;
        }
        $staff = StaffUser::query()->find($id);

        return $staff !== null && $staff->isActive() && ! $staff->isLocked() ? $staff : null;
    }

    private function wrongCode(Request $request, StaffUser $staff, string $route): RedirectResponse
    {
        $this->auth->recordFailedSecondFactor($staff, 'sign_in');
        $tries = (int) $request->session()->get('staff.pending_tries', 0) + 1;
        if ($tries >= self::MAX_CODE_TRIES) {
            return $this->restart($request);
        }
        $request->session()->put('staff.pending_tries', $tries);

        return redirect()->route($route)->withErrors(['code' => __('admin.code_wrong')]);
    }

    private function restart(Request $request): RedirectResponse
    {
        $request->session()->forget(['staff.pending_id', 'staff.pending_at', 'staff.pending_tries']);

        return redirect()->route('admin.login')->with('status', __('admin.start_again'));
    }

    private function completeLogin(Request $request, StaffUser $staff, string $method): void
    {
        $request->session()->forget(['staff.pending_id', 'staff.pending_at', 'staff.pending_tries']);
        $request->session()->regenerate(true);
        Auth::guard('staff')->login($staff);
        $now = now()->getTimestamp();
        $request->session()->put(['staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
        $this->auth->recordSuccessfulLogin($staff, $method);
    }
}
