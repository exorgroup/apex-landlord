<?php

namespace Apex\Landlord\Core\Events;

use Apex\Landlord\Core\Models\Tenant;

/** An operator suspended the tenant (the owner has been emailed). */
class TenantSuspended extends TenantEvent
{
    public function __construct(Tenant $tenant, public readonly string $category, public readonly string $reason, public readonly ?string $by = null)
    {
        parent::__construct($tenant);
    }
}
