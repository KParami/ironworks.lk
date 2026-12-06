<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OtpChallenge extends Model
{
    use HasUuids;

    protected $fillable = ['id', 'phone_hash', 'phone_e164', 'purpose', 'code_hash', 'attempts', 'ip_hash', 'locale', 'sms_sent', 'expires_at', 'consumed_at'];

    protected $hidden = ['phone_e164', 'phone_hash', 'code_hash'];

    protected function casts(): array
    {
        return [
            'phone_e164' => 'encrypted',
            'sms_sent' => 'boolean',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }
}
