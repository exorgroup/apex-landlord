<?php

namespace Apex\Landlord\Tests\Fixtures;

use Apex\Landlord\Core\Contracts\SeedsTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Contracts\Tenant;

/** A host seeder that records what it was called with, and in which database. */
class RecordingSeeder implements SeedsTenant
{
    public array $calls = [];

    public bool $fail = false;

    public function seed(Tenant $tenant): void
    {
        $this->calls[] = ['seed', $tenant->getTenantKey(), DB::connection()->getName()];
        if ($this->fail) {
            throw new \RuntimeException('seeding failed');
        }
    }

    public function setUpOwner(Tenant $tenant, Model $owner): void
    {
        $owner->forceFill(['role' => 'Super Admin'])->save();
        $this->calls[] = ['owner', $owner->email];
    }
}
