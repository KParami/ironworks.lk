<?php

namespace App\Domain\Labour\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A provider's offer of named workers and day rates (FR-LAB-04). */
class LabourOffer extends Model
{
    use HasUuids;

    protected $table = 'labour_offers';

    protected $guarded = ['*'];

    protected $casts = ['valid_until' => 'date'];

    /** @return BelongsTo<LabourRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(LabourRequest::class, 'request_id');
    }

    /** @return HasMany<LabourOfferWorker, $this> */
    public function workers(): HasMany
    {
        return $this->hasMany(LabourOfferWorker::class, 'offer_id');
    }
}
