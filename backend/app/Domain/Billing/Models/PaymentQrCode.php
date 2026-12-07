<?php

namespace App\Domain\Billing\Models;

use App\Domain\Staff\Models\StaffUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The bank-issued LankaQR merchant code shown to payers. One active, at most one waiting for approval.
 *
 * @property string $id
 * @property string $storage_key
 * @property string $sha256
 * @property int $width
 * @property int $height
 * @property string $status
 * @property string|null $note
 * @property string $uploaded_by_staff_id
 * @property string|null $decided_by_staff_id
 */
class PaymentQrCode extends Model
{
    use HasUuids;

    protected $fillable = [];

    public static function active(): ?self
    {
        return self::query()->where('status', 'active')->first();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'uploaded_by_staff_id');
    }
}
