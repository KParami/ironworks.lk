<?php

namespace App\Domain\Support\Models;

use App\Domain\Files\Models\StoredFile;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $message_id
 * @property string $file_id
 */
class SupportAttachment extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['message_id', 'file_id'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(SupportMessage::class, 'message_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
