<?php

namespace Apex\Landlord\Core\Contracts;

use Apex\Landlord\Core\Models\Tenant;

/**
 * Carries a host's own per-tenant data into the entitlement snapshot alongside the
 * plan, e.g. Pando's tenant-settings baseline. Registered in `landlord.snapshot.extensions`.
 *
 * Extras are refreshed on every sync, including while a plan change is pending: they are
 * independent of billing.
 */
interface ExtendsSnapshot
{
    /**
     * CENTRAL context. The values to store, merged into the snapshot's `extras` under
     * the keys returned (choose keys unique to the extension).
     *
     * @return array<string, mixed>
     */
    public function build(Tenant $tenant): array;

    /**
     * TENANT context, after the snapshot row is written: act on the extras, e.g.
     * tighten stored tenant settings to a new baseline.
     *
     * @param  array<string, mixed>  $extras  everything in the snapshot's `extras`
     */
    public function apply(array $extras): void;
}
