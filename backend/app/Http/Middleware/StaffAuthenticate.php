<?php

namespace App\Http\Middleware;

use App\Domain\Staff\Models\StaffUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin console pages: a staff member who passed password AND MFA, is still active,
 * and whose session is within the idle and absolute limits (SEC-01, T-22).
 * Status is re-read on every request, so suspending staff ends their access at once.
 */
class StaffAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('staff');
        /** @var StaffUser|null $staff */
        $staff = $guard->user();
        if ($staff === null) {
            return redirect()->route('admin.login');
        }

        $session = $request->session();
        $now = now()->getTimestamp();
        $startedAt = (int) $session->get('staff.authenticated_at', 0);
        $lastSeen = (int) $session->get('staff.last_seen', 0);
        $idle = (int) config('ironworks.staff.idle_minutes') * 60;
        $absolute = (int) config('ironworks.staff.absolute_hours') * 3600;

        $fresh = $staff->fresh();
        $expired = $startedAt === 0 || $now - $startedAt > $absolute || $now - $lastSeen > $idle;
        if ($fresh === null || ! $fresh->isActive() || $fresh->isLocked() || ! $fresh->hasMfa() || $expired) {
            self::signOut($request);

            return redirect()->route('admin.login')->with('status', __('admin.session_ended'));
        }

        $session->put('staff.last_seen', $now);

        return $next($request);
    }

    public static function signOut(Request $request): void
    {
        Auth::guard('staff')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
