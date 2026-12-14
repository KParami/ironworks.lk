<?php

namespace App\Http\Controllers\Site;

use App\Domain\Content\Services\SeoService;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocaleFromRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** robots.txt and sitemap.xml for the public website (IW-103). Outside production everything is closed to crawlers. */
class SiteSeoController extends Controller
{
    public function robots(Request $request): Response
    {
        $base = $request->getSchemeAndHttpHost();
        $body = SeoService::production()
            ? "User-agent: *\nDisallow: /account\nDisallow: /sign-in\nDisallow: /go/\nDisallow: /my-\nDisallow: /portal\nDisallow: /policies\nAllow: /\n\nSitemap: {$base}/sitemap.xml\n"
            : "User-agent: *\nDisallow: /\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function sitemap(Request $request, SeoService $seo): Response
    {
        abort_unless(SeoService::production(), 404);
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";
        foreach ($seo->sitemap($request->getSchemeAndHttpHost()) as $u) {
            $loc = e($u['loc']);
            $sep = str_contains($u['loc'], '?') ? '&amp;' : '?';
            $xml .= "<url><loc>{$loc}</loc>".($u['lastmod'] !== null ? "<lastmod>{$u['lastmod']}</lastmod>" : '');
            foreach (SetLocaleFromRequest::SUPPORTED as $l) {
                $xml .= "<xhtml:link rel=\"alternate\" hreflang=\"{$l}\" href=\"{$loc}{$sep}lang={$l}\"/>";
            }
            $xml .= "<xhtml:link rel=\"alternate\" hreflang=\"x-default\" href=\"{$loc}\"/></url>\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
