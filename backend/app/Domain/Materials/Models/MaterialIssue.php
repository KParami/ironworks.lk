<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Wrong, damaged or missing goods reported by the customer (FR-MAT-08). */
class MaterialIssue extends Model
{
    use HasUuids;

    protected $table = 'material_issues';

    protected $guarded = ['*'];

    protected $casts = [];
}
