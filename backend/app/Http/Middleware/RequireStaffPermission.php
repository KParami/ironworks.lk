<?php

namespace App\Http\Middleware;

use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** `staff.can:<permission>` or `staff.can:<a>|<b>` (any of) — deny by default for admin pages (CFG3-05). Runs after `staff`. */
class RequireStaffPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $staff = Auth::guard('staff')->user();
        if (! $staff instanceof StaffUser) {
            abort(403);
        }
        foreach (explode('|', $permission) as $p) {
            if ($staff->hasPermission(StaffPermission::from($p))) {
                return $next($request);
            }
        }
        abort(403);

    }
}
