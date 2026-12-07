<?php

namespace App\Domain\Jobs\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $quote_id
 * @property string $sender_actor_id
 * @property string $body
 * @property Carbon|null $read_at
 * @property Carbon $created_at
 */
class QuoteMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $casts = ['read_at' => 'datetime', 'created_at' => 'datetime'];
}
