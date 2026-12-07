<?php

namespace Apex\Landlord\Core\Jobs;

use Apex\Landlord\Core\Entitlements\SnapshotService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Stancl\Tenancy\Contracts\TenantWithDatabase;

/**
 * Writes a new tenant's first entitlement snapshot, at the end of the provisioning pipeline
 * (CreateDatabase → MigrateDatabase → THIS), once its database and the snapshot table exist.
 * Constructed with the tenant by stancl's JobPipeline.
 */
class SyncTenantSnapshot implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(protected TenantWithDatabase $tenant) {}

    public function handle(SnapshotService $snapshots): void
    {
        $snapshots->sync($this->tenant);
    }
}
