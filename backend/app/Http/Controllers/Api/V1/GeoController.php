<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Geo\GeoService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Public list of provinces and districts with "open" status (GEO-01). Cacheable; no personal data. */
class GeoController extends Controller
{
    public function districts(Request $request, GeoService $geo): JsonResponse|Response
    {
        $body = ['data' => $geo->tree()];
        $etag = '"geo-'.substr(hash('sha256', (string) json_encode($body)), 0, 32).'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'public, max-age=300'];
        if (in_array($etag, array_map('trim', explode(',', (string) $request->headers->get('If-None-Match'))), true)) {
            return response('', 304, $headers);
        }

        return response()->json($body, 200, $headers);
    }
}
