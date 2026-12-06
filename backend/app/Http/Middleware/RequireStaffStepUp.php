<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sensitive admin actions need an MFA code entered within the last few minutes (SEC-01 step-up). */
class RequireStaffStepUp
{
    public function handle(Request $request, Closure $next): Response
    {
        $at = (int) $request->session()->get('staff.step_up_at', 0);
        if (now()->getTimestamp() - $at > (int) config('ironworks.staff.step_up_minutes') * 60) {
            if ($request->isMethod('GET')) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return redirect()->route('admin.step-up');
        }

        return $next($request);
    }
}
