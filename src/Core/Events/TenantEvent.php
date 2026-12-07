<?php

namespace Apex\Landlord\Core\Events;

use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Base for the landlord's tenant lifecycle events: a host listens instead of the package
 * calling host code. (A deleted tenant: listen to stancl's own TenantDeleted.)
 */
abstract class TenantEvent
{
    use Dispatchable;

    public function __construct(public readonly Tenant $tenant) {}
}
