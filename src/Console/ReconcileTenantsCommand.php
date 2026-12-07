<?php

namespace Apex\Landlord\Console;

use Apex\Landlord\Core\Models\Tenant;
use Apex\Landlord\Core\Entitlements\ReconciliationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

// reconcile tenant snapshots + usage against central.
// Re-syncs stale snapshot caches automatically and reports usage that exceeds the
// licensed ceiling (an operator must act — we never delete tenant data). Scheduled
// daily by the package; also run on demand.
//
//   php artisan tenants:reconcile                 # all tenants, auto-fix stale caches
//   php artisan tenants:reconcile int             # one tenant
//   php artisan tenants:reconcile --no-fix        # report only, don't re-sync
//
// Exit code is non-zero when any over-licence usage remains, so a scheduled run can
// alert.
class ReconcileTenantsCommand extends Command
{
    protected $signature = 'tenants:reconcile {tenant? : A single tenant id (default: all)} {--no-fix : Report only; do not re-sync stale snapshots}';

    protected $description = 'Reconcile tenant entitlement snapshots and usage against central';

    public function handle(ReconciliationService $reconciler): int
    {
        $fix = ! $this->option('no-fix');

        if ($id = $this->argument('tenant')) {
            $tenant = Tenant::model()::find($id);
            if (! $tenant) {
                $this->error("Tenant [{$id}] not found.");

                return self::FAILURE;
            }
            $report = [$reconciler->reconcile($tenant, $fix)];
        } else {
            $report = $reconciler->reconcileAll($fix);
        }

        $rows = [];
        $overTotal = 0;
        $resynced = 0;

        foreach ($report as $r) {
            if (isset($r['error'])) {
                $rows[] = [$r['tenant'], '—', 'ERROR', '—', $r['error']];

                continue;
            }

            $over = $r['over_limit'];
            $overTotal += count($over);
            $resynced += $r['resynced'] ? 1 : 0;

            $overText = $over
                ? collect($over)->map(fn ($o) => "{$o['resource']} {$o['used']}/{$o['limit']} (+{$o['over_by']})")->implode(', ')
                : '—';

            foreach ($over as $o) {
                Log::warning('Entitlement over-limit', ['tenant' => $r['tenant']] + $o);
            }

            $rows[] = [
                $r['tenant'],
                $r['plan'] ?? '—',
                $r['status'],
                $r['stale'] ? ($r['resynced'] ? 'stale → re-synced' : 'stale') : 'ok',
                $overText,
            ];
        }

        $this->table(['Tenant', 'Plan', 'Status', 'Cache', 'Over-limit'], $rows);
        $this->line("Re-synced: {$resynced}   Over-limit findings: {$overTotal}");

        return $overTotal > 0 ? self::FAILURE : self::SUCCESS;
    }
}
