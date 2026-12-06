<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefreshToken extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'auth_refresh_tokens';

    protected $fillable = ['session_id', 'token_hash', 'expires_at', 'used_at', 'replaced_by_id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AuthSession::class, 'session_id');
    }
}
