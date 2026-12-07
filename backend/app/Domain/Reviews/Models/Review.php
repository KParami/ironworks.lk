<?php

namespace App\Domain\Reviews\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $quote_id
 * @property string $request_id
 * @property string $provider_actor_id
 * @property string $customer_actor_id
 * @property int $rating
 * @property string|null $body
 * @property string|null $reply
 * @property Carbon|null $replied_at
 * @property Carbon|null $hidden_at
 * @property string|null $hidden_reason
 * @property Carbon $created_at
 */
class Review extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected $casts = ['rating' => 'integer', 'replied_at' => 'datetime', 'hidden_at' => 'datetime'];

    /** Public view: no customer identity. @return array<string, mixed> */
    public function toPublic(): array
    {
        return ['id' => $this->id, 'rating' => $this->rating, 'body' => $this->body, 'reply' => $this->reply,
            'created_at' => $this->created_at->utc()->toIso8601ZuluString()];
    }
}
