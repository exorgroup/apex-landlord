<?php

namespace Apex\Landlord\Core\Models;

/**
 * One day's platform-wide metrics snapshot. Written daily by the metrics snapshot
 * command and read by the landlord dashboard for trends and period deltas.
 * Product-specific counts (e.g. Pando's active displays) come from CollectsMetrics collectors, in `extras`.
 */
class PlatformMetric extends Model
{
    protected $fillable = ['date', 'tenants', 'paid_subs', 'free_subs', 'mrr_cents', 'extras'];

    protected function casts(): array
    {
        return ['date' => 'date', 'extras' => 'array'];
    }
}
