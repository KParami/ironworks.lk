<?php

namespace App\Domain\Employment\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobApplication extends Model
{
    use HasUuids;

    protected $table = 'job_applications';

    protected $guarded = ['*'];

    protected $casts = ['shared' => 'array'];

    /** @return BelongsTo<JobVacancy, $this> */
    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(JobVacancy::class, 'vacancy_id');
    }

    /** @return HasMany<JobApplicationEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(JobApplicationEvent::class, 'application_id')->orderBy('created_at');
    }
}
