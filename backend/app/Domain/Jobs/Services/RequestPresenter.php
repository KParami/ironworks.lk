<?php

namespace App\Domain\Jobs\Services;

use App\Domain\Geo\Support\SriLankaGeo;
use App\Domain\Jobs\Models\Quote;
use App\Domain\Jobs\Models\QuoteMessage;
use App\Domain\Jobs\Models\ServiceRequest;
use App\Domain\Providers\Models\ProviderProfile;

/** What each side may see (IW-032/037). Providers never see who the customer is; nobody sees phone numbers or addresses. */
class RequestPresenter
{
    /** @return array<string, mixed> */
    public function request(ServiceRequest $r, string $locale): array
    {
        return [
            'id' => $r->id, 'number' => $r->number, 'category' => $r->category->code, 'category_title' => $r->category->label($locale),
            'title' => $r->title, 'description' => $r->description, 'source_locale' => $r->source_locale,
            'district' => ['code' => $r->district, 'name' => SriLankaGeo::DISTRICTS[$r->district][$locale] ?? $r->district], 'area' => $r->area,
            'scope' => $r->scope, 'timing' => $r->timing, 'budget_min' => $r->budget_min, 'budget_max' => $r->budget_max,
            'status' => $r->status === 'open' && ! $r->closes_at->isFuture() ? 'expired' : $r->status,
            'closes_at' => $r->closes_at->utc()->toIso8601ZuluString(), 'created_at' => $r->created_at->utc()->toIso8601ZuluString(),
            'hidden_reason' => $r->hidden_reason,
            'completed_at' => $r->completed_at?->utc()->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function quote(Quote $q, string $viewerActorId): array
    {
        $profile = ProviderProfile::query()->where('actor_id', $q->provider_actor_id)->first();

        return [
            'id' => $q->id, 'request_id' => $q->request_id, 'version' => $q->version, 'amount' => $q->amount, 'price_basis' => $q->price_basis,
            'unit' => $q->unit, 'includes' => $q->includes, 'message' => $q->message, 'start_in_days' => $q->start_in_days,
            'duration_days' => $q->duration_days, 'valid_until' => $q->valid_until->toDateString(), 'status' => $q->status,
            'provider' => ['profile_id' => $profile?->id, 'name' => $profile?->public_name ?? '—'],
            'unread' => QuoteMessage::query()->where('quote_id', $q->id)->where('sender_actor_id', '!=', $viewerActorId)->whereNull('read_at')->count(),
            'updated_at' => $q->updated_at->utc()->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function message(QuoteMessage $m, string $viewerActorId): array
    {
        return ['id' => $m->id, 'mine' => $m->sender_actor_id === $viewerActorId, 'body' => $m->body,
            'created_at' => $m->created_at->utc()->toIso8601ZuluString(), 'read' => $m->read_at !== null];
    }
}
