<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Models\AuthSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Website pages that need sign-in (IW-050). Runs after PublicSite; sends guests to the sign-in page. */
class SiteAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->attributes->get(AuthSession::class) instanceof AuthSession) {
            if ($request->isMethod('GET')) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return redirect()->route('site.sign-in');
        }

        return $next($request);
    }
}
