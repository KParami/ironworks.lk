<?php

namespace App\Http\Middleware;

use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** `staff.can:<permission>` — deny by default for admin pages (CFG3-05). Runs after `staff`. */
class RequireStaffPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $staff = Auth::guard('staff')->user();
        $needed = StaffPermission::from($permission);
        if (! $staff instanceof StaffUser || ! $staff->hasPermission($needed)) {
            abort(403);
        }

        return $next($request);
    }
}
