<?php

namespace App\Domain\Materials\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** One line of a request for quotation. */
class MaterialRfqItem extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'material_rfq_items';

    protected $guarded = ['*'];
}
