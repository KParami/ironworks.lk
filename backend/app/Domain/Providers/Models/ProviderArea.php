<?php

namespace App\Domain\Providers\Models;

use Illuminate\Database\Eloquent\Model;

/** @property string $profile_id @property string $district */
class ProviderArea extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'district';

    protected $keyType = 'string';

    protected $guarded = ['*'];
}
