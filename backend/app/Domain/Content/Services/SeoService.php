<?php

namespace App\Domain\Content\Services;

use App\Domain\Config\Services\FeatureGate;
use App\Domain\Content\Models\LegalDocument;
use App\Domain\Employment\Services\EmploymentService;
use App\Domain\Materials\Services\MaterialService;
use App\Domain\Property\Services\PropertyService;
use App\Domain\Providers\Services\DirectoryService;
use App\Domain\Rentals\Services\RentalService;
use App\Http\Middleware\SetLocaleFromRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Search-engine rules for the public website (IW-103, SUR-01): only public listing and content pages are indexable, and
 * only in production; everything signed-in, private, transactional or filtered is noindex. Canonical and hreflang
 * links point at the same path in each language. The sitemap lists only what a guest can already open, without exact
 * locations, phone numbers or private data; no structured data or reviews are added (V5: none fabricated).
 */
class SeoService
{
    /** Public pages that may be indexed. */
    public const INDEXABLE = [
        'site.home', 'site.services', 'site.providers', 'site.provider', 'site.materials.index', 'site.materials.show',
        'site.property.index', 'site.property.show', 'site.jobs.index', 'site.jobs.show', 'site.rentals.index', 'site.rentals.show',
        'site.legal', 'site.help',
    ];

    /** Query keys that do not make a different page (language, page number). */
    private const NEUTRAL_QUERY = ['lang', 'page'];

    /** Upper bound per sitemap (protocol allows 50,000; kept small until a sitemap index is needed). */
    public const SITEMAP_MAX = 5000;

    public function __construct(private readonly FeatureGate $gate) {}

    public static function production(): bool
    {
        return app()->environment('production');
    }

    /**
     * 'index' for a clean public page in production; 'noindex, follow' for a filtered public list (links still useful);
     * 'noindex, nofollow' for everything else.
     */
    public function robots(Request $request): string
    {
        if (! self::production() || ! $request->isMethod('GET') || ! in_array($request->route()?->getName(), self::INDEXABLE, true)) {
            return 'noindex, nofollow';
        }
        $extra = array_diff(array_keys($request->query()), self::NEUTRAL_QUERY);

        return $extra === [] ? 'index' : 'noindex, follow';
    }

    /** @return array{canonical: string, alternates: array<string, string>} */
    public function links(Request $request): array
    {
        $path = $request->url();
        $page = (int) $request->query('page', 1);
        $suffix = $page > 1 ? '&page='.$page : '';
        $alternates = [];
        foreach (SetLocaleFromRequest::SUPPORTED as $l) {
            $alternates[$l] = $path.'?lang='.$l.$suffix;
        }
        $alternates['x-default'] = $path.($page > 1 ? '?page='.$page : '');

        return ['canonical' => $alternates[app()->getLocale()] ?? $alternates['en'], 'alternates' => $alternates];
    }

    /**
     * Paths (absolute URLs) for the sitemap with their last change, cached for an hour. Disabled modules are left out.
     *
     * @return list<array{loc: string, lastmod: ?string}>
     */
    public function sitemap(string $base): array
    {
        return Cache::remember('seo.sitemap.'.md5($base), 3600, function () use ($base) {
            $out = [];
            $add = function (string $path, $at = null) use (&$out, $base) {
                if (count($out) < self::SITEMAP_MAX) {
                    $out[] = ['loc' => rtrim($base, '/').$path, 'lastmod' => $at?->utc()->toDateString()];
                }
            };
            foreach (['/', '/services', '/providers', '/help'] as $p) {
                $add($p);
            }
            foreach (LegalDocument::query()->where('status', 'published')->orderBy('kind')->get(['kind', 'updated_at']) as $d) {
                $add('/legal/'.$d->kind, $d->updated_at);
            }
            // Same id the public provider page already uses.
            foreach (app(DirectoryService::class)->listed()->latest('updated_at')->limit(1000)->get(['provider_profiles.id', 'provider_profiles.updated_at']) as $p) {
                $add('/providers/'.$p->id, $p->updated_at);
            }
            if ($this->gate->enabled('materials', 'customer')) {
                $add('/materials');
                foreach (app(MaterialService::class)->listed()->latest('updated_at')->limit(1000)->get(['id', 'updated_at']) as $p) {
                    $add('/materials/'.$p->id, $p->updated_at);
                }
            }
            if ($this->gate->enabled('rentals', 'customer')) {
                $add('/rentals');
                foreach (app(RentalService::class)->listed()->latest('updated_at')->limit(1000)->get(['id', 'updated_at']) as $i) {
                    $add('/rentals/'.$i->id, $i->updated_at);
                }
            }
            if ($this->gate->enabled('property', 'customer')) {
                $add('/properties');
                foreach (app(PropertyService::class)->search([], 1000)->items() as $l) {
                    $add('/properties/'.$l->id, $l->updated_at);
                }
            }
            if ($this->gate->enabled('employment', 'customer')) {
                $add('/jobs');
                foreach (app(EmploymentService::class)->search([], 1000)->items() as $v) {
                    $add('/jobs/'.$v->id, $v->updated_at);
                }
            }

            return $out;
        });
    }
}
