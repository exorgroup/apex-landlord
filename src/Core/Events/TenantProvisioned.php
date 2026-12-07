<?php

namespace Apex\Landlord\Core\Events;

/**
 * A tenant is fully provisioned: database created and migrated, snapshot written, host seeding
 * and owner done (stancl's TenantCreated fires before all of that).
 */
class TenantProvisioned extends TenantEvent {}
