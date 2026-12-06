<?php

namespace App\Domain\Verification\Models;

use App\Domain\Files\Models\StoredFile;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $case_id
 * @property string $file_id
 * @property string $kind
 */
class VerificationDocument extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const KINDS = ['nic_front', 'nic_back', 'business_registration', 'authorization_letter', 'qualification', 'other'];

    protected $fillable = ['case_id', 'file_id', 'kind'];

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    public function verificationCase(): BelongsTo
    {
        return $this->belongsTo(VerificationCase::class, 'case_id');
    }
}
