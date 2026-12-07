<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Providers\Models\ProviderProfile;
use App\Domain\Providers\Models\ProviderService;
use App\Domain\Providers\Services\DirectoryService;
use App\Domain\Providers\Services\ProviderProfileService;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Providers (IW-030/031). Public: directory search and one provider (public fields only). Own profile: the profile in
 * X-Actor-Id; editing needs edit_profile and a service-provider role.
 */
class ProviderController extends Controller
{
    public function __construct(private readonly DirectoryService $directory, private readonly ProviderProfileService $profiles) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => ['nullable', 'string', 'regex:/^[A-Z](\.[0-9]{2})?$/'],
            'district' => ['nullable', 'string', 'regex:/^LK-[0-9]{2}$/'],
            'q' => ['nullable', 'string', 'max:100'],
            'locale' => ['nullable', Rule::in(['en', 'si', 'ta'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $locale = $data['locale'] ?? app()->getLocale();
        $page = $this->directory->search($data['category'] ?? null, $data['district'] ?? null, $data['q'] ?? null);

        return response()->json([
            'data' => collect($page->items())->map(fn (ProviderProfile $p) => $this->directory->toPublic($p, $locale))->values(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ])->header('Cache-Control', 'public, max-age=60');
    }

    public function show(Request $request, string $providerId): JsonResponse
    {
        $locale = in_array($request->query('locale'), ['en', 'si', 'ta'], true) ? (string) $request->query('locale') : app()->getLocale();
        $p = $this->directory->find($providerId) ?? throw new DomainException('not_found', 404);

        return response()->json($this->directory->toPublic($p, $locale) + ['reviews' => $this->directory->reviews($p)])->header('Cache-Control', 'public, max-age=60');
    }

    // ---------------------------------------------------------------- own profile

    private function ctx(Request $request): ActorContext
    {
        return $request->attributes->get(ActorContext::class);
    }

    /** @return array<string, mixed> */
    private function own(?ProviderProfile $p, string $locale): array
    {
        return [
            'profile' => $p === null ? null : ['id' => $p->id, 'public_name' => $p->public_name, 'bio' => $p->bio, 'bio_locale' => $p->bio_locale,
                'years_experience' => $p->years_experience, 'team_size' => $p->team_size, 'base_district' => $p->base_district, 'published' => $p->published,
                'hidden_reason' => $p->hidden_reason],
            'services' => $p === null ? [] : $p->services->map(fn (ProviderService $s) => $s->toApi($locale))->values()->all(),
            'districts' => $p === null ? [] : $p->areas->pluck('district')->values()->all(),
            'listed' => ProviderProfileService::missing($p?->loadMissing('actor')) === [],
            'missing' => ProviderProfileService::missing($p),
        ];
    }

    public function mine(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);

        return response()->json($this->own($this->profiles->get($ctx->user, $ctx->actor), app()->getLocale()));
    }

    public function saveProfile(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate([
            'public_name' => ['required', 'string', 'min:2', 'max:80', 'not_regex:/[<>]/'],
            'bio' => ['nullable', 'string', 'max:1000', 'not_regex:/[<>]/'],
            'bio_locale' => ['nullable', Rule::in(['en', 'si', 'ta'])],
            'years_experience' => ['nullable', 'integer', 'min:0', 'max:70'],
            'team_size' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'base_district' => ['nullable', 'string', 'regex:/^LK-[0-9]{2}$/'],
            'published' => ['required', 'boolean'],
        ]);

        return response()->json($this->own($this->profiles->saveProfile($ctx->user, $ctx->actor, $data), app()->getLocale()));
    }

    public function saveServices(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate([
            'services' => ['present', 'array', 'max:'.ProviderProfileService::MAX_SERVICES],
            'services.*.category' => ['required', 'string', 'regex:/^[A-Z]\.[0-9]{2}$/'],
            'services.*.price_basis' => ['required', Rule::in(ProviderService::BASES)],
            'services.*.price_amount' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'services.*.unit' => ['nullable', 'string', 'max:30', 'not_regex:/[<>]/'],
            'services.*.note' => ['nullable', 'string', 'max:200', 'not_regex:/[<>]/'],
        ]);

        return response()->json($this->own($this->profiles->saveServices($ctx->user, $ctx->actor, $data['services']), app()->getLocale()));
    }

    public function saveAreas(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $data = $request->validate(['districts' => ['present', 'array', 'max:25'], 'districts.*' => ['string', 'regex:/^LK-[0-9]{2}$/']]);

        return response()->json($this->own($this->profiles->saveAreas($ctx->user, $ctx->actor, $data['districts']), app()->getLocale()));
    }
}
