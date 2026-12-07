<?php

namespace Apex\Landlord\Core\Contracts;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Contracts\Tenant;

/**
 * The host's seeding of a newly provisioned tenant. Both steps run INSIDE `$tenant->run()`,
 * after the tenant migrations, called by TenantProvisioner, never by stancl's SeedDatabase job
 * (which proved unreliable in Pando: only the first role was seeded in production).
 */
interface SeedsTenant
{
    /** Roles, permissions and starting data, before the owner exists. */
    public function seed(Tenant $tenant): void;

    /**
     * The owner (the host's user model, already saved with name, email and password) has
     * been created: give it its role and any host-specific attributes.
     */
    public function setUpOwner(Tenant $tenant, Model $owner): void;
}
