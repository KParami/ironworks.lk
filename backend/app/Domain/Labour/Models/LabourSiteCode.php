<?php

namespace App\Domain\Labour\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Labour part 2 (IW-099). */
class LabourSiteCode extends Model
{
    use HasUuids;

    protected $table = 'labour_site_codes';

    protected $guarded = ['*'];

    protected $casts = ['work_date' => 'date'];
}
