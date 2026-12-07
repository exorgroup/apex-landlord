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
    /**
     * The tenancy settings every landlord app needs, so a host does not have to publish stancl's
     * config for them (found installing into a blank app, L5):
     *   - `landlord.tenancy.central_domains`: the first hosts the console, tenants are its
     *     subdomains. stancl's default list starts with 127.0.0.1, which cannot have subdomains.
     *   - `landlord.tenancy.scoped_database_users`: each tenant database gets its own MySQL user,
     *     allowed only that database (stancl's permission-controlled manager).
     *   - `landlord.tenancy.tenant_asset_urls` (off): stancl rewrites asset() on tenant domains to
     *     its per-tenant /tenancy/assets route, which 500s Vite's built JS and CSS (a blank page).
     * First thing in boot(): after every package has merged its config (in register(), setting
     * `tenancy.database.managers.*` before stancl merged its own replaced stancl's whole
     * `tenancy.database` block: merging is one level deep), and before the routes read the
     * central domains.
     */
    private function tenancyDefaults(): void
    {
        $config = $this->app['config'];

        $domains = $config->get('landlord.tenancy.central_domains');
        if (is_string($domains)) {
            $domains = array_values(array_filter(array_map('trim', explode(',', $domains))));
        }
        if (! empty($domains)) {
            $config->set('tenancy.central_domains', $domains);
        }

        if (! $config->get('landlord.tenancy.tenant_asset_urls', false)) {
            $config->set('tenancy.filesystem.asset_helper_tenancy', false);
        }

        if ($config->get('landlord.tenancy.scoped_database_users', true)) {
            foreach (['mysql', 'mariadb'] as $driver) {
                $config->set("tenancy.database.managers.{$driver}", \Stancl\Tenancy\TenantDatabaseManagers\PermissionControlledMySQLDatabaseManager::class);
            }
        }
    }

    /**
     * A published `config/landlord.php` is a snapshot of the version it was published from, and
     * Laravel merges package config one level deep: a key the package adds later inside an existing
     * block is simply missing. When that key is a new screen's route mapping, the gate (which refuses
     * a route it cannot map) blocks the screen, and the menu never lists it (found upgrading App1 to
     * 0.1.2). So the package completes the host's copy at boot, the host always winning:
     *
     *   - `routes`, `actions`, `pages`: every package key the host has not set.
     *   - `nav.items`: every package item (by `key`) missing from the host's list; `nav.hide` lists
     *     keys the host does not want (theirs or ours). Host-only items still belong in `nav.extra`.
     *   - any other block (`operators`, `tenancy`, `licence`…): each missing single value one level
     *     down. Missing nested arrays are left alone: those are the host's own lists and maps.
     *
     * First in boot(), before anything reads these keys.
     */
    private function completePublishedConfig(): void
    {
        $config = $this->app['config'];
        $defaults = require __DIR__.'/../config/landlord.php';
        $host = (array) $config->get('landlord', []);

        foreach (['routes', 'actions', 'pages'] as $map) {
            $config->set("landlord.{$map}", array_merge((array) ($defaults[$map] ?? []), (array) ($host[$map] ?? [])));
        }

        $items = (array) $config->get('landlord.nav.items', []);
        $have = array_column($items, 'key');
        foreach ((array) ($defaults['nav']['items'] ?? []) as $item) {
            if (! in_array($item['key'], $have, true)) {
                $items[] = $item;
            }
        }
        $hide = (array) $config->get('landlord.nav.hide', []);
        $config->set('landlord.nav.items', array_values(array_filter($items, fn (array $item) => ! in_array($item['key'] ?? null, $hide, true))));

        foreach ($defaults as $block => $values) {
            if (in_array($block, ['routes', 'actions', 'pages', 'nav'], true) || ! is_array($values) || array_is_list($values) || ! is_array($host[$block] ?? null)) {
                continue;
            }
            foreach ($values as $key => $value) {
                if (! is_array($value) && ! array_key_exists($key, $host[$block])) {
                    $config->set("landlord.{$block}.{$key}", $value);
                }
            }
        }
    }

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
        $this->completePublishedConfig();
        $this->tenancyDefaults();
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
     *
     * apex-autentica's Core tables go into every tenant database too: autentica checks
     * suspensions on every sign-in and `web` request (EnsureAccountActive, RefuseSuspendedLogin),
     * in whichever database is current, so a tenant without them cannot sign in at all (found
     * installing into a blank app, L5). They also let a host's tenant side use autentica groups.
     */
    private function contributeTenantMigrations(): void
    {
        $config = $this->app['config'];
        $params = (array) $config->get('tenancy.migration_parameters', []);
        $paths = (array) ($params['--path'] ?? []);

        $ours = [realpath(__DIR__.'/../database/migrations/tenant')];
        if ($config->get('landlord.operators.autentica_migrations', true) && class_exists(\Apex\Autentica\AutenticaServiceProvider::class)) {
            $root = dirname((new \ReflectionClass(\Apex\Autentica\AutenticaServiceProvider::class))->getFileName(), 2);
            $ours[] = realpath($root.'/database/tenant/migrations/core');
        }

        $missing = array_values(array_filter($ours, fn ($p) => $p && ! in_array($p, $paths, true)));
        if ($missing) {
            $params['--path'] = array_values(array_merge($paths, $missing));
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
