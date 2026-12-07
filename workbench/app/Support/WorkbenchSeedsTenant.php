<?php

namespace Workbench\App\Support;

use Apex\Landlord\Core\Contracts\SeedsTenant;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Contracts\Tenant;

/** The workbench host's tenant seeding: nothing beyond the owner. */
class WorkbenchSeedsTenant implements SeedsTenant
{
    public function seed(Tenant $tenant): void {}

    public function setUpOwner(Tenant $tenant, Model $owner): void {}
}
