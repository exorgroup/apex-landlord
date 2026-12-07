<?php

namespace Apex\Landlord\Core\Contracts;

use Apex\Landlord\Core\Models\Tenant;

/**
 * An extra tab on the console's tenant page (e.g. Pando's displays), registered in
 * `landlord.tenant.tabs`. A tab that throws is shown with an error, never breaking the page.
 */
interface ProvidesTenantTab
{
    /** Unique among tabs. */
    public function key(): string;

    public function label(): string;

    /**
     * CENTRAL context; use $tenant->run() to read the tenant database.
     *
     * @return array<string, mixed> the tab's data, passed to the page as-is
     */
    public function data(Tenant $tenant): array;
}
