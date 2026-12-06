<?php

namespace App\Domain\Support\Models;

use App\Domain\Staff\Models\StaffUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $ticket_id
 * @property string $author_type
 * @property string|null $author_user_id
 * @property string|null $author_staff_id
 * @property string $body
 * @property bool $internal
 * @property Carbon $created_at
 */
class SupportMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['ticket_id', 'author_type', 'author_user_id', 'author_staff_id', 'body', 'internal'];

    protected function casts(): array
    {
        return ['internal' => 'boolean', 'created_at' => 'datetime'];
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SupportAttachment::class, 'message_id');
    }

    public function staffAuthor(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'author_staff_id');
    }
}
