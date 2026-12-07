<?php

namespace Apex\Landlord\Core\Events;

use Apex\Landlord\Core\Models\Tenant;

/**
 * The tenant's subscription changed: plan switch, resource add-ons, cancel, resume, a paid
 * signup completing. `$change` is a short label, `$detail` the from → to / add-on summary.
 */
class SubscriptionChanged extends TenantEvent
{
    public function __construct(Tenant $tenant, public readonly string $change, public readonly string $detail = '', public readonly ?string $actor = null)
    {
        parent::__construct($tenant);
    }
}
