<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string $document_id
 * @property string $kind
 * @property int $version
 * @property string $locale
 * @property string $channel
 * @property Carbon $accepted_at
 */
class PolicyAcceptance extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $fillable = ['user_id', 'document_id'];

    protected $casts = ['accepted_at' => 'datetime', 'version' => 'integer'];
}
