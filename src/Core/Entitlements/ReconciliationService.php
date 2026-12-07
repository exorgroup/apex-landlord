<?php

namespace Apex\Landlord\Core\Entitlements;

use Apex\Landlord\Core\Models\EntitlementSnapshot;
use Apex\Landlord\Core\Models\Tenant;

// Phase D4 (MULTITENANCY.md §5): the detective control over the snapshot cache. For
// each tenant it checks two kinds of drift against CENTRAL (the source of truth):
//
//   1. Cache drift  — the tenant-DB snapshot no longer matches what central would
//      compute (a missed re-sync). Safe to auto-fix: re-mirror it.
//   2. Usage drift  — actual resource usage in the tenant DB exceeds the licensed
//      ceiling (a downgrade not yet acted on, a direct-DB insert, or — until D3 wires
//      preventive caps — an unguarded create). NOT auto-fixable: reported for an
//      operator to resolve (we never delete a tenant's data).
//
// build() reads central and is the authoritative limit set, so over-limit checks use
// it rather than the (possibly stale) stored snapshot.
class ReconciliationService
{
    public function __construct(private SnapshotService $snapshots) {}

    public function reconcile(Tenant $tenant, bool $fixStale = true): array
    {
        $expected = $this->snapshots->build($tenant); // central truth
        $resourceModels = config('landlord.resources', []);

        // One trip into the tenant DB: read the stored snapshot + count actual usage.
        [$stored, $usage] = $tenant->run(function () use ($resourceModels) {
            $snap = EntitlementSnapshot::current();
            // Backstop for the auto-switch (§4.2): promote a due pending plan change for
            // dormant tenants the lazy (on-read) promotion hasn't reached.
            if ($snap && $snap->pendingIsDue()) {
                $snap->promotePending();
            }
            $stored = $snap ? [
                'plan_id' => $snap->plan_id,
                'status' => $snap->status,
                'features' => $snap->features ?? [],
                'limits' => $snap->limits ?? [],
            ] : null;

            $usage = [];
            foreach ($resourceModels as $key => $model) {
                $usage[$key] = (int) $model::count();
            }

            return [$stored, $usage];
        });

        $stale = $this->isStale($expected, $stored);
        if ($stale && $fixStale) {
            $this->snapshots->sync($tenant);
        }

        // Over-licence usage, measured against the authoritative (central) limits.
        $over = [];
        foreach (($expected['limits'] ?? []) as $key => $limit) {
            $used = $usage[$key] ?? 0;
            if ($limit !== null && $used > (int) $limit) {
                $over[] = [
                    'resource' => $key,
                    'limit' => (int) $limit,
                    'used' => $used,
                    'over_by' => $used - (int) $limit,
                ];
            }
        }

        return [
            'tenant' => $tenant->getKey(),
            'plan' => $expected['plan_name'],
            'status' => $expected['status'],
            'stale' => $stale,
            'resynced' => $stale && $fixStale,
            'over_limit' => $over,
            'usage' => $usage,
            'limits' => $expected['limits'] ?? [],
        ];
    }

    // Reconcile every tenant; a tenant whose DB is unreachable is reported, not fatal.
    public function reconcileAll(bool $fixStale = true): array
    {
        $report = [];
        foreach (Tenant::model()::cursor() as $tenant) {
            try {
                $report[] = $this->reconcile($tenant, $fixStale);
            } catch (\Throwable $e) {
                report($e);
                $report[] = ['tenant' => $tenant->getKey(), 'error' => $e->getMessage()];
            }
        }

        return $report;
    }

    // The stored cache is stale if absent or any meaningful field differs from central.
    private function isStale(array $expected, ?array $stored): bool
    {
        if ($stored === null) {
            return true;
        }

        return $expected['plan_id'] !== $stored['plan_id']
            || $expected['status'] !== ($stored['status'] ?? null)
            || $this->norm($expected['features']) !== $this->norm($stored['features'])
            || $this->norm($expected['limits']) !== $this->norm($stored['limits']);
    }

    // Order-independent comparison key for an associative array.
    private function norm(mixed $arr): string
    {
        $arr = (array) $arr;
        ksort($arr);

        return json_encode($arr);
    }
}
