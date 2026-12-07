<?php

namespace Apex\Landlord\Core\Contracts;

use Apex\Landlord\Core\Models\Tenant;

/**
 * Who on the TENANT side is told about its licence (payment failed, grace ending, paused,
 * restored). The default is the tenant's billing email; a host adds its own people, e.g. Pando's
 * tenant Super Admins (via $tenant->run()).
 */
interface BillingContacts
{
    /** @return list<string> */
    public function for(Tenant $tenant): array;
}
