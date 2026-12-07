<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Content\Models\HelpArticle;
use App\Domain\Content\Models\LegalDocument;
use App\Domain\Content\Services\LegalService;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Legal documents, acceptance (IW-028) and help articles (IW-047). Reading is public; accepting needs sign-in. */
class ContentController extends Controller
{
    public function __construct(private readonly LegalService $legal) {}

    private function locale(Request $request): string
    {
        return in_array($request->query('locale'), ['en', 'si', 'ta'], true) ? (string) $request->query('locale') : app()->getLocale();
    }

    public function legalIndex(Request $request): JsonResponse
    {
        $l = $this->locale($request);

        return response()->json(['data' => $this->legal->allCurrent()->map(fn (LegalDocument $d) => $d->toPublic($l, false))->values()])
            ->header('Cache-Control', 'public, max-age=300');
    }

    public function legalShow(Request $request, string $kind): JsonResponse
    {
        $d = in_array($kind, LegalDocument::KINDS, true) ? $this->legal->current($kind) : null;
        if ($d === null) {
            throw new DomainException('not_found', 404);
        }

        return response()->json($d->toPublic($this->locale($request)))->header('Cache-Control', 'public, max-age=300');
    }

    public function pending(Request $request): JsonResponse
    {
        $l = $this->locale($request);

        return response()->json(['data' => $this->legal->pending($request->user())->map(fn (LegalDocument $d) => $d->toPublic($l, false))->values()]);
    }

    public function accept(Request $request): Response
    {
        $data = $request->validate(['kind' => ['required', Rule::in(LegalDocument::KINDS)], 'version' => ['required', 'integer', 'min:1'], 'locale' => ['required', Rule::in(['en', 'si', 'ta'])]]);
        $this->legal->accept($request->user(), $data['kind'], (int) $data['version'], $data['locale'], 'app');

        return response()->noContent();
    }

    public function help(Request $request): JsonResponse
    {
        $l = $this->locale($request);
        $audience = in_array($request->query('audience'), ['customer', 'provider'], true) ? $request->query('audience') : null;
        $list = HelpArticle::query()->where('published', true)->when($audience !== null, fn ($q) => $q->whereIn('audience', ['all', $audience]))
            ->orderBy('sort_order')->get();

        return response()->json(['data' => $list->map(fn (HelpArticle $a) => $a->toPublic($l))->values()])->header('Cache-Control', 'public, max-age=300');
    }
}
