<?php

namespace App\Domain\Labour\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A worker committed to a request; never two overlapping live commitments (DB EXCLUDE). */
class LabourAssignment extends Model
{
    use HasUuids;

    protected $table = 'labour_assignments';

    protected $guarded = ['*'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'released_at' => 'datetime'];

    /** @return BelongsTo<LabourWorker, $this> */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(LabourWorker::class, 'worker_id');
    }

    /** @return HasMany<LabourAttendance, $this> */
    public function attendance(): HasMany
    {
        return $this->hasMany(LabourAttendance::class, 'assignment_id');
    }
}
