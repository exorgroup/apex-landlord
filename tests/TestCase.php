<?php

namespace Apex\Landlord\Tests;

use Apex\Landlord\LandlordServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [
            // As a real host has them: stancl supplies the tenant id generator (without it
            // Eloquent treats tenants.id as auto-increment) and Cashier its config.
            \Inertia\ServiceProvider::class,   // assertInertia(); the pages are the host's
            \Stancl\Tenancy\TenancyServiceProvider::class,
            \Laravel\Cashier\CashierServiceProvider::class,
            \Apex\Locale\LocaleServiceProvider::class,   // VAT bands (Malta seeded) for the sales report
            \Apex\Signature\SignatureServiceProvider::class,
            \Apex\Autentica\AutenticaServiceProvider::class,   // landlord operators, groups, permissions
            \Apex\AutenticaUi\AutenticaUiServiceProvider::class,   // Groups & permissions screen (admin.roles)
            LandlordServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');
        config()->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        // stancl's central connection (a host names it in .env).
        config()->set('tenancy.database.central_connection', 'testing');
        // Test requests go to http://localhost: make it the (primary) central domain.
        config()->set('tenancy.central_domains', ['localhost']);
        // No bootstrappers: $tenant->run() runs its callback on this same database, so the
        // services' central→tenant flows are testable here. Real database-per-tenant
        // switching is tested with the tenancy wiring (slice 4).
        config()->set('tenancy.bootstrappers', []);
        // ...and no stancl event map (provisioning pipelines): TenancyTestCase turns it on.
        config()->set('landlord.tenancy.wire', false);

        // Independent of testbench.yaml (the workbench's settings): in-memory cache and session.
        config()->set('cache.default', 'array');
        config()->set('session.driver', 'array');

        config()->set('app.key', 'base64:'.base64_encode(str_repeat('t', 32)));

        // The pages are the HOST's build; there is no Pages/ folder here to find them in.
        config()->set('inertia.testing.ensure_pages_exist', false);

        // Stands in for the host's root view.
        config()->set('view.paths', [__DIR__.'/views']);
    }
}
