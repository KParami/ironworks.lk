<?php

namespace App\Domain\Ads\Models;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Identity\Models\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An advert campaign (FR-ADS-02/03). Stored status: draft → submitted → awaiting_payment → paid (or rejected/cancelled).
 * What people see is derived: scheduled / active / paused / ended — live only when paid (or approved free),
 * not paused, and today within the dates.
 *
 * @property string $id
 * @property string $number
 * @property string $actor_id
 * @property string $placement_id
 * @property string $title
 * @property array<string, string> $headline
 * @property array<string, string> $body
 * @property string|null $link_url
 * @property list<string> $districts
 * @property Carbon $start_on
 * @property Carbon $end_on
 * @property string|null $price
 * @property string|null $price_per_day
 * @property string|null $discount
 * @property string $status
 * @property bool $paused
 * @property bool $free
 * @property string|null $creative_file_id
 * @property string|null $creative_key
 * @property string|null $invoice_id
 * @property string|null $reviewed_by_staff_id
 * @property string|null $message_to_advertiser
 * @property Carbon|null $submitted_at
 */
class AdCampaign extends Model
{
    use HasUuids;

    protected $fillable = [];

    protected $attributes = ['status' => 'draft', 'paused' => false, 'free' => false];

    protected function casts(): array
    {
        return ['headline' => 'array', 'body' => 'array', 'districts' => 'array', 'start_on' => 'date', 'end_on' => 'date', 'price' => 'decimal:2', 'price_per_day' => 'decimal:2', 'discount' => 'decimal:2',
            'paused' => 'boolean', 'free' => 'boolean', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    /** @param Builder<AdCampaign> $q */
    public function scopeLive(Builder $q): void
    {
        $today = now('Asia/Colombo')->toDateString();
        $q->where('status', 'paid')->where('paused', false)->where('start_on', '<=', $today)->where('end_on', '>=', $today);
    }

    public function placement(): BelongsTo
    {
        return $this->belongsTo(AdPlacement::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function displayStatus(): string
    {
        if ($this->status !== 'paid') {
            return $this->status;
        }
        $today = now('Asia/Colombo')->toDateString(); // compare calendar days in Sri Lanka time, not instants

        return match (true) {
            $this->end_on->toDateString() < $today => 'ended',
            $this->paused => 'paused',
            $this->start_on->toDateString() > $today => 'scheduled',
            default => 'active',
        };
    }

    /** @return array<string, mixed> What the advertiser sees about their own campaign. */
    public function toOwnerApi(?array $stats = null): array
    {
        return [
            'id' => $this->id, 'number' => $this->number, 'placement' => $this->placement?->code, 'title' => $this->title,
            'headline' => $this->headline, 'body' => $this->body, 'link_url' => $this->link_url, 'districts' => $this->districts,
            'start_on' => $this->start_on->toDateString(), 'end_on' => $this->end_on->toDateString(), 'price' => $this->price, 'price_per_day' => $this->price_per_day, 'discount' => $this->discount,
            'status' => $this->displayStatus(), 'free' => $this->free, 'has_creative' => $this->creative_file_id !== null || $this->creative_key !== null,
            'invoice_id' => $this->invoice_id, 'message' => $this->message_to_advertiser,
            'stats' => $stats ?? ['impressions' => 0, 'clicks' => 0],
        ];
    }
}
