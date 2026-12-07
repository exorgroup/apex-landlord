<?php

namespace Apex\Landlord\Core\Models;

use Illuminate\Database\Eloquent\Builder;

/**
 * A scheduled resource reduction awaiting the next renewal. The cap tightens
 * immediately (SnapshotService reads these); the Stripe quantity/price drops when
 * ResourceBilling::applyDueDowngrades() runs at the period boundary.
 */
class PendingDowngrade extends Model
{
    protected $fillable = [
        'tenant_id',
        'resource_key',
        'target_qty',
        'effective_at',
        'applied_at',
    ];

    protected $casts = [
        'target_qty' => 'integer',
        'effective_at' => 'datetime',
        'applied_at' => 'datetime',
    ];

    // Un-applied reductions whose effective date has passed (ready to apply at renewal).
    public function scopeDue(Builder $query): Builder
    {
        return $query->whereNull('applied_at')->where('effective_at', '<=', now());
    }
}
