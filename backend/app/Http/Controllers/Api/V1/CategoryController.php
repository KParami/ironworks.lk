<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Services\CategoryService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Public service categories (IW-024, CAT-01): enabled only, titles in the reader's language, cacheable. */
class CategoryController extends Controller
{
    public function index(Request $request, CategoryService $categories): JsonResponse|Response
    {
        $data = $request->validate([
            'locale' => ['nullable', Rule::in(['en', 'si', 'ta'])],
            'module' => ['nullable', Rule::in(Category::MODULES)],
        ]);
        $locale = $data['locale'] ?? app()->getLocale();
        $body = ['data' => $categories->tree($locale, $data['module'] ?? null)];
        $etag = '"cat-'.$categories->version().'-'.$locale.'-'.($data['module'] ?? 'all').'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'public, max-age=300', 'Vary' => 'Accept-Language'];
        if (in_array($etag, array_map('trim', explode(',', (string) $request->headers->get('If-None-Match'))), true)) {
            return response('', 304, $headers);
        }

        return response()->json($body, 200, $headers);
    }
}
