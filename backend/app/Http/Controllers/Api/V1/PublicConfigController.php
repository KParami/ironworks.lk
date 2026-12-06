<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Config\Services\ConfigService;
use App\Domain\Config\Support\ConfigRegistry;
use App\Domain\Config\Support\HomeSections;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Published, safe settings for the app and website (MOB-C01, BRAND-04, CFG-05/06).
 * Only keys marked public; typed values; no code. ETag lets clients cache and revalidate cheaply.
 */
class PublicConfigController extends Controller
{
    public function __invoke(Request $request, ConfigService $config): JsonResponse|Response
    {
        $active = $config->active();
        $v = $config->effectiveValues($active);
        $modules = [];
        foreach (array_keys(ConfigRegistry::MODULES) as $name) {
            $modules[$name] = $v['module.'.$name];
        }
        $body = [
            'version' => $active?->version ?? 0,
            'schema_version' => ConfigRegistry::SCHEMA_VERSION,
            'published_at' => $active?->effective_at?->utc()->toIso8601String(),
            'min_app_version' => ['android' => $v['app.min_version.android'], 'ios' => $v['app.min_version.ios']],
            'maintenance' => ['enabled' => $v['maintenance.enabled'], 'message' => $v['maintenance.message']],
            'announcement' => ['enabled' => $v['announcement.enabled'], 'text' => $v['announcement.text']],
            'support' => ['email' => $v['support.email'], 'hours' => $v['support.hours']],
            // Public company details (OD-01). Empty strings until the owner fills them in.
            'company' => [
                'trading_name' => $v['company.trading_name'], 'legal_name' => $v['company.legal_name'],
                'registration_no' => $v['company.registration_no'], 'address' => $v['company.address'],
                'phone' => $v['company.phone'], 'email' => $v['company.email'],
            ],
            'limits' => ['max_upload_mb' => $v['limits.max_upload_mb']],
            // Per-module, per-mode switches (IW-026). `flags` keeps the v1 shape for older app builds.
            'modules' => $modules,
            'flags' => array_map(fn (array $m) => $m['customer'] || $m['provider'], $modules),
            'districts_open' => $v['geo.open_districts'],
            'theme' => $v['theme'],
            // Only sections that are switched on and inside their date window (CFG-04).
            'home' => ['customer' => HomeSections::visible($v['home.customer']), 'provider' => HomeSections::visible($v['home.provider'])],
            'home_sections' => HomeSections::visible($v['home.customer']), // v1/v2 shape
        ];
        $etag = '"cfg-'.substr(hash('sha256', (string) json_encode($body)), 0, 32).'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'public, max-age=60'];

        if (in_array($etag, array_map('trim', explode(',', (string) $request->headers->get('If-None-Match'))), true)) {
            return response('', 304, $headers);
        }

        return response()->json($body, 200, $headers);
    }
}
