<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdPlacement;
use App\Domain\Ads\Services\AdDeliveryService;
use App\Domain\Ads\Services\AdService;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Services\ActorAccess;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Adverts (IW-071). Public: GET /ads, the re-drawn creative image and impression/click counting — only live
 * campaigns, always labelled sponsored, no personal data. Advertiser: campaigns of the profile in X-Actor-Id
 * (manage_billing); another profile's campaign looks missing.
 */
class AdController extends Controller
{
    public function __construct(private readonly AdService $ads, private readonly AdDeliveryService $delivery, private readonly ActorAccess $access) {}

    // ---------------------------------------------------------------- public

    public function serve(Request $request): JsonResponse
    {
        $data = $request->validate([
            'placement' => ['required', 'string', 'max:40', 'regex:/^[a-z_]+$/'],
            'district' => ['nullable', 'string', 'regex:/^LK-\d{2}$/'],
            'locale' => ['nullable', Rule::in(['en', 'si', 'ta'])],
        ]);

        return response()->json(['data' => $this->delivery->serve($data['placement'], $data['district'] ?? null, $data['locale'] ?? app()->getLocale())])
            ->header('Cache-Control', 'public, max-age=60');
    }

    public function creative(string $campaignId): Response
    {
        $c = AdCampaign::query()->live()->find($campaignId);
        $disk = Storage::disk((string) config('ironworks.files.disk'));
        if ($c === null || $c->creative_key === null || ! $disk->exists($c->creative_key)) {
            throw new DomainException('not_found', 404);
        }

        return response((string) $disk->get($c->creative_key), 200, [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=300', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    public function event(Request $request, string $campaignId): Response
    {
        $data = $request->validate(['type' => ['required', Rule::in(['impression', 'click'])]]);
        // Viewer = hashed network address + browser; stored only as a daily one-way key and purged after 7 days.
        $this->delivery->record($campaignId, $data['type'], $request->ip().'|'.substr((string) $request->userAgent(), 0, 200));

        return response()->noContent(); // same answer whether counted or not (no probing)
    }

    // ---------------------------------------------------------------- advertiser

    private function ctx(Request $request, bool $mutating = false): ActorContext
    {
        $ctx = $request->attributes->get(ActorContext::class);
        $this->access->authorize($ctx->user, $ctx->actor, OrgAbility::ManageBilling, $mutating);

        return $ctx;
    }

    public function placements(Request $request): JsonResponse
    {
        $this->ctx($request);

        return response()->json([
            'data' => AdPlacement::query()->where('active', true)->orderBy('code')->get()->map(fn (AdPlacement $p) => $p->toApi())->values(),
            'rules' => $this->ads->rules(), // set by staff in Settings (IW-071b)
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request);
        $list = AdCampaign::query()->with('placement')->where('actor_id', $ctx->actor->id)->latest()->limit(100)->get();

        return response()->json(['data' => $list->map(fn (AdCampaign $c) => $c->toOwnerApi($this->delivery->totals($c->id)))->values()]);
    }

    public function show(Request $request, string $campaignId): JsonResponse
    {
        $ctx = $this->ctx($request);
        $c = AdCampaign::query()->with('placement')->where('actor_id', $ctx->actor->id)->find($campaignId) ?? throw new DomainException('not_found', 404);

        return response()->json($c->toOwnerApi($this->delivery->totals($c->id)));
    }

    public function store(Request $request): JsonResponse
    {
        $ctx = $this->ctx($request, true);

        return response()->json($this->ads->save($ctx->user, $ctx->actor, null, $this->validated($request))->toOwnerApi(), 201);
    }

    public function update(Request $request, string $campaignId): JsonResponse
    {
        $ctx = $this->ctx($request, true);

        return response()->json($this->ads->save($ctx->user, $ctx->actor, $campaignId, $this->validated($request))->toOwnerApi());
    }

    public function setCreative(Request $request, string $campaignId): JsonResponse
    {
        $ctx = $this->ctx($request, true);
        $data = $request->validate(['file_id' => ['required', 'uuid']]);

        return response()->json($this->ads->setCreative($ctx->user, $ctx->actor, $campaignId, $data['file_id'])->toOwnerApi());
    }

    public function submit(Request $request, string $campaignId): JsonResponse
    {
        $ctx = $this->ctx($request, true);

        return response()->json($this->ads->submit($ctx->user, $ctx->actor, $campaignId)->toOwnerApi());
    }

    public function cancel(Request $request, string $campaignId): JsonResponse
    {
        $ctx = $this->ctx($request, true);

        return response()->json($this->ads->cancel($ctx->user, $ctx->actor, $campaignId)->toOwnerApi());
    }

    public function pause(Request $request, string $campaignId): JsonResponse
    {
        $ctx = $this->ctx($request, true);
        $data = $request->validate(['paused' => ['required', 'boolean']]);

        return response()->json($this->ads->setPaused($ctx->user, $ctx->actor, $campaignId, (bool) $data['paused'])->toOwnerApi());
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'placement' => ['required', 'string', 'max:40'],
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'headline' => ['required', 'array:en,si,ta'],
            'headline.*' => ['nullable', 'string', 'max:60'],
            'body' => ['nullable', 'array:en,si,ta'],
            'body.*' => ['nullable', 'string', 'max:140'],
            'link_url' => ['nullable', 'string', 'max:300'],
            'districts' => ['nullable', 'array', 'max:25'],
            'districts.*' => ['string', 'regex:/^LK-\d{2}$/'],
            'start_on' => ['required', 'date_format:Y-m-d'],
            'end_on' => ['required', 'date_format:Y-m-d'],
        ]);
    }
}
