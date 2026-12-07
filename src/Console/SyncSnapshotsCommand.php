<?php

namespace Apex\Landlord\Console;

use Apex\Landlord\Core\Models\Tenant;
use Apex\Landlord\Core\Entitlements\SnapshotService;
use Illuminate\Console\Command;

// (Re)build the tenant-DB entitlement snapshot from central. With no
// argument it mirrors every tenant; pass a tenant id to mirror just one. Used for
// backfilling existing tenants and for ops recovery.
class SyncSnapshotsCommand extends Command
{
    protected $signature = 'tenants:snapshot {tenant? : A single tenant id (default: all)}';

    protected $description = 'Mirror plan entitlements from central into tenant DB snapshots';

    public function handle(SnapshotService $snapshots): int
    {
        if ($id = $this->argument('tenant')) {
            $tenant = Tenant::model()::find($id);
            if (! $tenant) {
                $this->error("Tenant [{$id}] not found.");

                return self::FAILURE;
            }
            $snapshots->sync($tenant);
            $this->info("Snapshot synced for tenant [{$id}].");

            return self::SUCCESS;
        }

        $snapshots->syncAll();
        $this->info('Snapshots synced for all tenants.');

        return self::SUCCESS;
    }
}
