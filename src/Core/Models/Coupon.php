<?php

namespace Apex\Landlord\Core\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A discount: a local definition synced to a Stripe Coupon + Promotion Code, applied
 * to a tenant's subscription at subscribe time.
 */
class Coupon extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'code', 'discount_type', 'percent_off', 'amount_off', 'currency',
        'duration', 'duration_in_months', 'max_redemptions', 'is_active',
        'expires_at', 'plan_ids',
    ];

    protected function casts(): array
    {
        return [
            'percent_off' => 'decimal:2',
            'amount_off' => 'integer',
            'is_active' => 'boolean',
            'expires_at' => 'datetime',
            'plan_ids' => 'array',
        ];
    }
}
