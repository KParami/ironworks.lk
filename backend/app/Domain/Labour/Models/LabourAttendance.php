<?php

namespace App\Domain\Labour\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One worker-day: recorded by the provider, confirmed or disputed by the customer; earlier versions kept (FR-LAB-06). */
class LabourAttendance extends Model
{
    use HasUuids;

    protected $table = 'labour_attendance';

    protected $guarded = ['*'];

    protected $casts = ['work_date' => 'date', 'overtime_approved' => 'boolean', 'history' => 'array', 'revision' => 'integer', 'site_code_verified' => 'boolean'];

    /** @return BelongsTo<LabourAssignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(LabourAssignment::class, 'assignment_id');
    }
}
