<?php

namespace App\Domain\Labour\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Labour part 2 (IW-099). */
class LabourChange extends Model
{
    use HasUuids;

    protected $table = 'labour_changes';

    protected $guarded = ['*'];

    protected $casts = ['from_date' => 'date', 'new_end_date' => 'date', 'decided_at' => 'datetime'];
}
