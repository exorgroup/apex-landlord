<?php

namespace Apex\Landlord\Tests\Fixtures;

use Stancl\Tenancy\Contracts\TenantWithDatabase;

/** A host provisioning job (`landlord.provisioning.jobs`): records the database it ran against. */
class MarkProvisioned
{
    public static array $ran = [];

    public function __construct(protected TenantWithDatabase $tenant) {}

    public function handle(): void
    {
        self::$ran[] = $this->tenant->database()->getName();
    }
}
