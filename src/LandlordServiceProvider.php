<?php

namespace Apex\Landlord;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class LandlordServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/landlord.php', 'landlord');

        // A host binds its own (e.g. apex-autentica-backed); bindIf keeps that binding.
        $this->app->bindIf(Core\Contracts\OperatorDirectory::class, Core\Operators\ConfiguredOperators::class);
        $this->app->bindIf(Core\Contracts\BillingContacts::class, Core\Licence\DefaultBillingContacts::class);
        // Per request: it caches the snapshot and the central re-check for the request.
        $this->app->scopedIf(Core\Entitlements\Entitlements::class);

        $this->adoptAutenticaUi();
    }

    /**
     * apex-autentica-ui's Groups & permissions screen is the console's (D13): behind the landlord
     * gate and menu, on the landlord's page. Set in register() because autentica-ui loads its
     * routes in its boot(). Only while the host has left autentica-ui's defaults alone.
     */
    private function adoptAutenticaUi(): void
    {
        $config = $this->app['config'];
        if (in_array($config->get('autentica-ui.middleware'), [null, ['web', 'auth']], true)) {
            $config->set('autentica-ui.middleware', ['web', 'auth', 'landlord.gate', 'landlord.share']);
        }
        if (in_array($config->get('autentica-ui.pages.roles'), [null, 'Admin/Roles/Index'], true)) {
            $config->set('autentica-ui.pages.roles', 'Landlord/Groups/Index');
        }
    }

    public function boot(): void
    {
        $this->contributeGateMap();
        $this->contributeTenantMigrations();

        // stancl's default tenant model knows nothing of billing: use ours unless the host set
        // its own (e.g. a subclass of Core\Models\Tenant).
        if (in_array(config('tenancy.tenant_model'), [null, \Stancl\Tenancy\Database\Models\Tenant::class], true)) {
            config(['tenancy.tenant_model' => Core\Models\Tenant::class]);
        }

        // The tenant is Cashier's billable (subscriptions.tenant_id), whichever class the host uses.
        \Laravel\Cashier\Cashier::useCustomerModel(Core\Models\Tenant::model());

        // The console's "sign in as" needs stancl's impersonation feature (bootstrapped lazily,
        // when Tenancy is first resolved, so adding it here is early enough).
        $features = (array) config('tenancy.features', []);
        if (! in_array(\Stancl\Tenancy\Features\UserImpersonation::class, $features, true)) {
            config(['tenancy.features' => [...$features, \Stancl\Tenancy\Features\UserImpersonation::class]]);
        }

        if (config('landlord.tenancy.wire', true)) {
            Tenancy\TenancyWiring::register();
            Tenancy\TenancyWiring::prioritiseMiddleware($this->app->make(\Illuminate\Contracts\Http\Kernel::class));
        }

        // Central migrations; the tenant ones run through stancl (contributeTenantMigrations).
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadOperatorAuthMigrations();

        if (config('landlord.http.central', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/central.php');

            // Guests on a central domain go to the landlord login, elsewhere to the app's `login`.
            if (config('landlord.redirect_guests', true)) {
                \Illuminate\Auth\Middleware\Authenticate::redirectUsing(function ($request) {
                    if (in_array($request->getHost(), (array) config('tenancy.central_domains', []), true)) {
                        return route('landlord.login');
                    }

                    return \Illuminate\Support\Facades\Route::has('login') ? route('login') : null;
                });
            }
        }
        if (config('landlord.http.tenant', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/tenant.php');
        }

        // A failed checkout is never silent (U15-14).
        \Illuminate\Support\Facades\Event::listen(Core\Events\CheckoutFailed::class, Core\Operators\AlertOnCheckoutFailed::class);
        // Stripe webhooks: subscription re-sync + licence (U15-15).
        \Illuminate\Support\Facades\Event::listen(\Laravel\Cashier\Events\WebhookHandled::class, Core\Licence\HandleStripeWebhook::class);

        $router = $this->app['router'];
        $router->aliasMiddleware('landlord.gate', Http\Middleware\EnsureLandlordPermission::class);
        $router->aliasMiddleware('landlord.share', Http\Middleware\ShareLandlordNav::class);
        $router->aliasMiddleware('landlord.feature', Http\Middleware\EnsureFeatureEnabled::class);
        $router->aliasMiddleware('landlord.tenant-active', Http\Middleware\EnsureTenantActive::class);

        // Landlord Administrators may not be renamed, deleted or re-permissioned in autentica-ui.
        config(['autentica.permissions.protected_groups' => array_values(array_unique(array_merge(
            (array) config('autentica.permissions.protected_groups', ['Administrators']),
            [Core\Operators\LandlordResources::ADMIN_GROUP],
        )))]);
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'landlord');

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\InstallCommand::class,
                Console\SyncStripeCommand::class,
                Console\SyncSnapshotsCommand::class,
                Console\ReconcileTenantsCommand::class,
                Console\MetricsSnapshotCommand::class,
                Console\ApplyDueDowngradesCommand::class,
                Console\OperatorCommand::class,
                Console\EnforceGraceCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/landlord.php' => config_path('landlord.php'),
            ], 'landlord-config');
        }

        if (config('landlord.schedule', true)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('tenants:reconcile')->daily()->withoutOverlapping();
                $schedule->command('metrics:snapshot')->dailyAt('23:55')->withoutOverlapping();
                $schedule->command('billing:apply-downgrades')->hourly()->withoutOverlapping();
                $schedule->command('billing:enforce-grace')->hourly()->withoutOverlapping();
            });
        }
    }

    /**
     * apex-autentica's Core tables in the CENTRAL database, for landlord operators. autentica
     * publishes its migrations to ONE path (the tenant folder whenever stancl is installed), so
     * the landlord loads them for central itself. Laravel keys migrations by filename, so a host
     * that also publishes them into database/migrations does not get them twice.
     */
    private function loadOperatorAuthMigrations(): void
    {
        if (! config('landlord.operators.autentica_migrations', true) || ! class_exists(\Apex\Autentica\AutenticaServiceProvider::class)) {
            return;
        }

        $root = dirname((new \ReflectionClass(\Apex\Autentica\AutenticaServiceProvider::class))->getFileName(), 2);
        $this->loadMigrationsFrom($root.'/database/tenant/migrations/core');
    }

    /**
     * Add the package's tenant migrations to the paths stancl migrates every tenant database
     * with, so a host needs no config for them. Paths are absolute (`--realpath`).
     */
    private function contributeTenantMigrations(): void
    {
        $config = $this->app['config'];
        $params = (array) $config->get('tenancy.migration_parameters', []);
        $paths = (array) ($params['--path'] ?? []);
        $ours = realpath(__DIR__.'/../database/migrations/tenant');

        if ($ours && ! in_array($ours, $paths, true)) {
            $params['--path'] = array_values(array_merge($paths, [$ours]));
            $params['--realpath'] = true;
            $config->set('tenancy.migration_parameters', $params);
        }
    }

    /**
     * Add `landlord.routes` and `landlord.actions` to the host gate's map, PER KEY,
     * the host winning on a collision.
     *
     * Not `mergeConfigFrom`: it merges one level deep, so a host with its own
     * `routes` array would replace ours whole and the screens would ship ungated —
     * the gate passes any route its map does not list.
     *
     * In `boot`, after every provider has registered, so a published
     * `config/landlord.php` (which may rename `gate_config`) is the one read.
     */
    private function contributeGateMap(): void
    {
        $config = $this->app['config'];
        $target = $config->get('landlord.gate_config', 'autentica');

        foreach (['routes', 'actions'] as $section) {
            $config->set(
                "{$target}.{$section}",
                array_merge($config->get("landlord.{$section}", []), $config->get("{$target}.{$section}", []))
            );
        }

        // The landlord's custom actions (suspend, impersonate, bill) on the permissions screen;
        // per key, the host winning.
        $config->set('autentica.permissions.custom.actions', array_merge(
            Core\Operators\LandlordResources::customActions(),
            (array) $config->get('autentica.permissions.custom.actions', []),
        ));
    }
}
