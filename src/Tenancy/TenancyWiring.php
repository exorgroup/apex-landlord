<?php

namespace Apex\Landlord\Tenancy;

use Apex\Landlord\Core\Jobs\SyncTenantSnapshot;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Event;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Jobs;
use Stancl\Tenancy\Listeners;
use Stancl\Tenancy\Middleware;

/**
 * The stancl/tenancy event map the landlord needs, registered by the package so a host does
 * NOT publish stancl's own TenancyServiceProvider stub (two maps would provision twice).
 *
 * - TenantCreated: CreateDatabase → MigrateDatabase → SyncTenantSnapshot → the host's
 *   `landlord.provisioning.jobs`. stancl's SeedDatabase is deliberately absent: seeding runs in
 *   TenantProvisioner via Core\Contracts\SeedsTenant (SeedDatabase proved unreliable in Pando).
 * - TenantDeleted: DeleteDatabase.
 * - TenancyInitialized / TenancyEnded: bootstrap and revert.
 * - Tenancy middleware gets the highest priority.
 *
 * A host adds its own listeners (e.g. a permission-cache reset on TenancyBootstrapped) with
 * Event::listen as usual. Disable all of this with `landlord.tenancy.wire = false`.
 */
class TenancyWiring
{
    public static function register(): void
    {
        // Built when the event fires, not at boot: `landlord.provisioning.jobs` may be set after
        // this provider boots (another provider, a test) and must not be silently missed.
        Event::listen(Events\TenantCreated::class, function (Events\TenantCreated $event) {
            $pipeline = JobPipeline::make(array_merge(
                [Jobs\CreateDatabase::class, Jobs\MigrateDatabase::class, SyncTenantSnapshot::class],
                (array) config('landlord.provisioning.jobs', []),
            ))->send(fn (Events\TenantCreated $e) => $e->tenant)
                ->shouldBeQueued((bool) config('landlord.provisioning.queued', false));

            ($pipeline->toListener())($event);
        });

        Event::listen(Events\TenantDeleted::class, JobPipeline::make([Jobs\DeleteDatabase::class])
            ->send(fn (Events\TenantDeleted $event) => $event->tenant)
            ->shouldBeQueued(false)
            ->toListener());

        Event::listen(Events\TenancyInitialized::class, Listeners\BootstrapTenancy::class);
        Event::listen(Events\TenancyEnded::class, Listeners\RevertToCentralContext::class);

        // apex-autentica caches permissions under `{prefix}.User.{id}`: central operator #1 and
        // tenant user #1 would share an entry on any cache store that does not follow the tenant
        // connection (file, redis). Scope its prefix and tag to the context on every switch.
        self::scopeAuthCache(null);
        Event::listen(Events\TenancyBootstrapped::class, fn (Events\TenancyBootstrapped $e) => self::scopeAuthCache((string) $e->tenancy->tenant->getTenantKey()));
        Event::listen(Events\RevertedToCentralContext::class, fn () => self::scopeAuthCache(null));
    }

    /** null = central. */
    public static function scopeAuthCache(?string $tenantKey): void
    {
        $scope = $tenantKey === null ? 'autentica_permissions.central' : 'autentica_permissions.t.'.$tenantKey;
        config(['autentica.permissions.cache.prefix' => $scope, 'autentica.permissions.cache.tag' => $scope]);
    }

    public static function prioritiseMiddleware(Kernel $kernel): void
    {
        foreach (array_reverse([
            Middleware\PreventAccessFromCentralDomains::class,
            Middleware\InitializeTenancyByDomain::class,
            Middleware\InitializeTenancyBySubdomain::class,
            Middleware\InitializeTenancyByDomainOrSubdomain::class,
            Middleware\InitializeTenancyByPath::class,
            Middleware\InitializeTenancyByRequestData::class,
        ]) as $middleware) {
            $kernel->prependToMiddlewarePriority($middleware);
        }
    }
}
