<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Device extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'platform', 'app_version', 'locale', 'push_token', 'push_token_hash', 'last_seen_at'];

    protected $hidden = ['push_token', 'push_token_hash'];

    protected function casts(): array
    {
        return ['push_token' => 'encrypted', 'last_seen_at' => 'datetime'];
    }
}
