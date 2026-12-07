<?php

namespace Apex\Landlord\Core\Models;

use Illuminate\Database\Eloquent\Model as Eloquent;

/**
 * The TENANT-database cache of plan entitlements. One row (id = 1) per tenant
 * database, written by SnapshotService from central and read by Entitlements. Lives
 * on the tenant connection, so it is only meaningful inside tenant context
 * (`$tenant->run()` / an identified request).
 *
 * It is a cache, not the security boundary: quota-consuming writes re-check central.
 */
class EntitlementSnapshot extends Eloquent
{
    public const ROW_ID = 1;

    public $incrementing = false;

    protected $keyType = 'int';

    public function getTable(): string
    {
        return Model::prefixed('entitlement_snapshot');
    }

    protected $fillable = [
        'id', 'plan_id', 'plan_name', 'plan_slug', 'cycle', 'status',
        'features', 'limits', 'storage_unit', 'extras', 'synced_at', 'licence_state', 'licence_valid_until',
        'pending_plan_name', 'pending_cycle', 'pending_features', 'pending_limits', 'pending_effective_at',
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'limits' => 'array',
            'extras' => 'array',
            'licence_valid_until' => 'datetime',
            'synced_at' => 'datetime',
            'pending_features' => 'array',
            'pending_limits' => 'array',
            'pending_effective_at' => 'datetime',
        ];
    }

    // A pending plan change is staged and its effective date has passed.
    public function pendingIsDue(): bool
    {
        return $this->pending_effective_at !== null && $this->pending_effective_at->isPast();
    }

    public function hasPending(): bool
    {
        return $this->pending_effective_at !== null;
    }

    // The single snapshot row, or null if the tenant has never been mirrored.
    public static function current(): ?self
    {
        return static::find(self::ROW_ID);
    }

    // The automatic switch (MULTITENANCY.md §4.2): promote the pending set to current
    // and clear pending. Called lazily on read (Entitlements) and by the reconcile
    // backstop. No-op if nothing is pending.
    public function promotePending(): void
    {
        if (! $this->hasPending()) {
            return;
        }

        $this->update([
            'plan_name' => $this->pending_plan_name ?? $this->plan_name,
            'cycle' => $this->pending_cycle ?? $this->cycle,
            'features' => $this->pending_features ?? $this->features,
            'limits' => $this->pending_limits ?? $this->limits,
            'pending_plan_name' => null,
            'pending_cycle' => null,
            'pending_features' => null,
            'pending_limits' => null,
            'pending_effective_at' => null,
            'synced_at' => now(),
        ]);
    }
}
