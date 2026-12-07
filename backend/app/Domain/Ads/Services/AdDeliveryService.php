<?php

namespace App\Domain\Ads\Services;

use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Ads\Models\AdPlacement;
use Illuminate\Support\Facades\DB;

/**
 * Serving and counting adverts (FR-ADS-05/06). Every advert is labelled sponsored. Targeting uses the place only
 * (district) — never identity data. Each viewer counts once per campaign, type and day (hashed key, kept 7 days).
 */
class AdDeliveryService
{
    /** @return list<array<string, mixed>> */
    public function serve(string $placementCode, ?string $district, string $locale): array
    {
        $p = AdPlacement::query()->where('code', $placementCode)->where('active', true)->first();
        if ($p === null) {
            return [];
        }
        $q = AdCampaign::query()->live()->where('placement_id', $p->id);
        if ($district !== null) {
            $q->where(fn ($w) => $w->whereRaw("districts = '[]'::jsonb")->orWhereRaw('districts @> ?::jsonb', [json_encode([$district])]));
        } else {
            $q->whereRaw("districts = '[]'::jsonb");
        }

        return $q->inRandomOrder()->limit($p->slots)->get()->map(fn (AdCampaign $c) => [
            'campaign_id' => $c->id,
            'sponsored' => true,
            'headline' => $c->headline[$locale] ?: ($c->headline['en'] ?: (array_values(array_filter($c->headline))[0] ?? '')),
            'body' => $c->body[$locale] ?: ($c->body['en'] ?? ''),
            'link_url' => $c->link_url,
            'image_url' => route('api.v1.ads.creative', ['campaignId' => $c->id]),
            'width' => $p->image_width,
            'height' => $p->image_height,
        ])->values()->all();
    }

    public function record(string $campaignId, string $type, string $viewer): bool
    {
        if (! in_array($type, ['impression', 'click'], true)) {
            return false;
        }
        $c = AdCampaign::query()->live()->find($campaignId);
        if ($c === null) {
            return false;
        }
        $day = now('Asia/Colombo')->toDateString();
        $key = hash('sha256', implode('|', [$day, $campaignId, $type, $viewer, (string) config('app.key')]));

        return DB::transaction(function () use ($key, $day, $campaignId, $type) {
            $inserted = DB::table('ad_event_keys')->insertOrIgnore(['key' => $key, 'day' => $day]);
            if ($inserted === 0) {
                return false; // already counted today
            }
            $col = $type === 'click' ? 'clicks' : 'impressions';
            DB::statement("INSERT INTO ad_daily_stats (campaign_id, day, impressions, clicks) VALUES (?, ?, ?, ?)
                ON CONFLICT (campaign_id, day) DO UPDATE SET {$col} = ad_daily_stats.{$col} + 1",
                [$campaignId, $day, $type === 'impression' ? 1 : 0, $type === 'click' ? 1 : 0]);

            return true;
        });
    }

    /** @return array{impressions: int, clicks: int} */
    public function totals(string $campaignId): array
    {
        $r = DB::table('ad_daily_stats')->where('campaign_id', $campaignId)->selectRaw('COALESCE(SUM(impressions),0) AS i, COALESCE(SUM(clicks),0) AS c')->first();

        return ['impressions' => (int) $r->i, 'clicks' => (int) $r->c];
    }

    public function purgeOldKeys(): int
    {
        return DB::table('ad_event_keys')->where('day', '<', now('Asia/Colombo')->subDays(7)->toDateString())->delete();
    }
}
