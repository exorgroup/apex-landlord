<?php

namespace Workbench\App\Providers;

use Apex\Landlord\Core\Billing\StripeSync;
use Apex\Landlord\Core\Contracts\SeedsTenant;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper;
use Workbench\App\Http\Middleware\HandleInertiaRequests;
use Workbench\App\Models\User;
use Workbench\App\Support\OfflineStripeSync;
use Workbench\App\Support\WorkbenchSeedsTenant;

/**
 * The workbench host app (D18): SQLite central database, one SQLite file per tenant, the
 * landlord on http://localhost:8000 and tenants on http://{tenant}.localhost:8000.
 */
class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config([
            'auth.providers.users.model' => User::class,
            'tenancy.central_domains' => ['localhost', '127.0.0.1'],
            'tenancy.database.central_connection' => 'sqlite',
            'tenancy.database.template_tenant_connection' => 'tenant_template',
            'database.connections.tenant_template' => ['driver' => 'sqlite', 'database' => null, 'prefix' => '', 'foreign_key_constraints' => true],
            'tenancy.database.prefix' => 'wb_tenant_',
            'tenancy.database.suffix' => '.sqlite',
            'tenancy.bootstrappers' => [DatabaseTenancyBootstrapper::class],
            'tenancy.migration_parameters' => ['--force' => true, '--realpath' => true, '--path' => [
                realpath(__DIR__.'/../../database/migrations/tenant'),
                realpath(__DIR__.'/../../../vendor/exorgroup/apex-autentica/database/tenant/migrations/core'),
            ]],
            'landlord.operators.emails' => ['ops@example.com'],
            // What the console counts in each tenant (the usage columns): the catalogue's `users`.
            'landlord.resources' => ['users' => \Workbench\App\Models\User::class],
            'landlord.dashboard.usage_resource' => 'users',
        ]);

        $this->app->bind(SeedsTenant::class, WorkbenchSeedsTenant::class);

        if (! config('cashier.secret')) {
            $this->app->bind(StripeSync::class, OfflineStripeSync::class);
        }
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'workbench');
        $this->app->make(Kernel::class)->appendMiddlewareToGroup('web', HandleInertiaRequests::class);
        config(['inertia.root_view' => 'workbench::app']);

        // The workbench has no tenant app of its own: its "dashboard" (where signup and
        // impersonation land) is the tenant's Billing page.
        \Illuminate\Support\Facades\Route::middleware(['web', \Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain::class, \Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains::class, 'auth'])
            ->get('/dashboard', fn () => redirect('/billing'))->name('workbench.tenant.dashboard');
    }
}
