<?php

namespace Apex\Landlord\Core\Events;

/**
 * The tenant's entitlement snapshot was re-mirrored from central (plan, limits, features,
 * extras). Fired in CENTRAL context after the tenant write; read the snapshot with $tenant->run().
 */
class SnapshotSynced extends TenantEvent {}
