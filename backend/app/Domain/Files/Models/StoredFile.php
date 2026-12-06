<?php

namespace App\Domain\Files\Models;

use App\Domain\Files\Support\FilePurpose;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $owner_actor_id
 * @property string $uploaded_by_user_id
 * @property FilePurpose $purpose
 * @property string $mime
 * @property int $declared_size_bytes
 * @property int|null $size_bytes
 * @property string|null $sha256
 * @property string $state
 * @property string|null $rejection_reason
 * @property bool $metadata_stripped
 * @property string|null $storage_key
 * @property Carbon $upload_expires_at
 */
class StoredFile extends Model
{
    use HasUuids;

    public const PENDING = 'pending_upload';

    public const QUARANTINED = 'quarantined';

    public const CLEAN = 'clean';

    public const INFECTED = 'infected';

    public const REJECTED = 'rejected';

    public const EXPIRED = 'expired';

    protected $table = 'files';

    protected $fillable = ['owner_actor_id', 'uploaded_by_user_id', 'purpose', 'mime', 'declared_size_bytes', 'upload_expires_at'];

    protected $hidden = ['storage_key', 'sha256', 'uploaded_by_user_id'];

    protected function casts(): array
    {
        return [
            'purpose' => FilePurpose::class,
            'metadata_stripped' => 'boolean',
            'scanned_at' => 'datetime',
            'upload_expires_at' => 'datetime',
            'declared_size_bytes' => 'integer',
            'size_bytes' => 'integer',
        ];
    }

    /** @return array<string, mixed> public shape (OpenAPI FileObject) */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'purpose' => $this->purpose->value,
            'mime' => $this->mime,
            'size_bytes' => $this->size_bytes,
            'state' => $this->state,
            'metadata_stripped' => $this->metadata_stripped,
            'rejection_reason' => $this->rejection_reason,
            'created_at' => $this->created_at?->utc()->toIso8601String(),
        ];
    }
}
