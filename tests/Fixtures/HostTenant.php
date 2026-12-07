<?php

namespace Apex\Landlord\Tests\Fixtures;

use Apex\Landlord\Core\Models\Tenant;

/** A host's own tenant class (as Pando keeps App\Models\Tenant). */
class HostTenant extends Tenant
{
    public function hostOnly(): string
    {
        return 'host:'.$this->getKey();
    }
}
