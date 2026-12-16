<?php

namespace App\Http\Middleware;

use App\Support\GuestPreview;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Visitors who are not signed in only get page 1 of a list (IW-124); asking for a later page goes back to page 1. */
class GuestFirstPage
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->query->has('page') && (string) $request->query('page') !== '1' && GuestPreview::limit($request) !== null) {
            $query = $request->query();
            unset($query['page']);

            return redirect()->to($request->url().($query === [] ? '' : '?'.http_build_query($query)));
        }

        return $next($request);
    }
}
