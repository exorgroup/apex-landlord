<?php

namespace Apex\Landlord\Core\Licence;

use Apex\Landlord\Core\Contracts\BillingContacts;
use Apex\Landlord\Core\Models\Tenant;

/** The tenant's billing email (set at provisioning: the owner's). */
class DefaultBillingContacts implements BillingContacts
{
    public function for(Tenant $tenant): array
    {
        return array_values(array_filter([(string) $tenant->billing_email]));
    }
}
