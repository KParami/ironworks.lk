<?php

namespace App\Domain\Privacy\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One consent change. Append-only: the current state is the latest row per purpose (PRIV-01).
 *
 * @property string $id
 * @property string $user_id
 * @property string $purpose
 * @property bool $granted
 * @property string $source
 * @property string $locale
 * @property Carbon $created_at
 */
class ConsentRecord extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'purpose', 'granted', 'source', 'locale'];

    protected function casts(): array
    {
        return ['granted' => 'boolean', 'created_at' => 'datetime'];
    }
}
