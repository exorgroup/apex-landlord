<?php

namespace Apex\Landlord\Core\Contracts;

/**
 * Adds a host's own platform-wide counts to the daily metrics row (stored in
 * `platform_metrics.extras`), e.g. Pando's active displays across every tenant database.
 * Registered in `landlord.metrics.collectors`.
 */
interface CollectsMetrics
{
    /**
     * CENTRAL context. Today's values, keyed by metric name (unique to the collector). A
     * collector may visit tenant databases with `$tenant->run()`; one that fails should skip
     * that tenant, not throw.
     *
     * @return array<string, int|float>
     */
    public function today(): array;
}
