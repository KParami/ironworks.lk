<?php

namespace App\Domain\Labour\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A worker named in an offer, with the skill and day rate. */
class LabourOfferWorker extends Model
{
    use HasUuids;

    protected $table = 'labour_offer_workers';

    protected $guarded = ['*'];

    protected $casts = [];

    /** @return BelongsTo<LabourWorker, $this> */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(LabourWorker::class, 'worker_id');
    }
}
