<?php

namespace Apex\Landlord\Tests\Tenancy;

use Apex\Landlord\Tests\TestCase;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper;

/**
 * Real database-per-tenant: the package's stancl wiring ON, each tenant in its own SQLite
 * file, central in memory.
 */
abstract class TenancyTestCase extends TestCase
{
    public function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        config()->set('landlord.tenancy.wire', true);
        config()->set('tenancy.bootstrappers', [DatabaseTenancyBootstrapper::class]);
        config()->set('tenancy.database.template_tenant_connection', 'tenant_template');
        config()->set('database.connections.tenant_template', ['driver' => 'sqlite', 'database' => null, 'prefix' => '']);
        config()->set('tenancy.database.prefix', 'lltest_');
        config()->set('tenancy.database.suffix', '.sqlite');
        // The host's own tenant migrations (users); the package appends its own at boot.
        // ...plus apex-autentica's, published to the tenant folder as a host whose tenant side uses
        // autentica would (its EnsureAccountActive runs on every tenant `web` request).
        config()->set('tenancy.migration_parameters', ['--force' => true, '--path' => [
            realpath(__DIR__.'/../Fixtures/tenant-migrations'),
            realpath(__DIR__.'/../../vendor/exorgroup/apex-autentica/database/tenant/migrations/core'),
        ], '--realpath' => true]);
        config()->set('auth.providers.users.model', \Apex\Landlord\Tests\Fixtures\User::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->removeTenantDatabases();   // leftovers of an aborted run
    }

    protected function tearDown(): void
    {
        $this->removeTenantDatabases();
        parent::tearDown();
    }

    /** Windows cannot delete a SQLite file a PDO connection still holds: end tenancy and close it first. */
    private function removeTenantDatabases(): void
    {
        if (function_exists('tenancy') && tenancy()->initialized) {
            tenancy()->end();
        }
        \Illuminate\Support\Facades\DB::purge('tenant');

        foreach (glob(database_path('lltest_*.sqlite')) as $file) {
            @unlink($file);
        }
    }
}
