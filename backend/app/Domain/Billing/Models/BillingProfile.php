<?php

namespace App\Domain\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Who an invoice is addressed to, per profile (person or business).
 *
 * @property string $id
 * @property string $actor_id
 * @property string $billing_name
 * @property string|null $billing_email
 * @property string|null $address
 * @property string|null $tax_id
 */
class BillingProfile extends Model
{
    use HasUuids;

    protected $fillable = ['actor_id', 'billing_name', 'billing_email', 'address', 'tax_id'];

    /** @return array<string, string|null> */
    public function toApi(): array
    {
        return ['billing_name' => $this->billing_name, 'billing_email' => $this->billing_email, 'address' => $this->address, 'tax_id' => $this->tax_id];
    }
}
