<?php

namespace App\Domain\Employment\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class JobVacancy extends Model
{
    use HasUuids;

    protected $table = 'job_vacancies';

    protected $guarded = ['*'];

    protected $casts = ['skills' => 'array', 'published_at' => 'datetime', 'expires_at' => 'datetime', 'no_fee_confirmed_at' => 'datetime'];
}
