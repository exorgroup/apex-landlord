<?php

namespace Apex\Landlord\Http\Middleware;

use Apex\Landlord\Core\Entitlements\Entitlements;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `landlord.feature:<key>`: the plan feature gate. Blocks a route unless the tenant's plan
 * unlocks the feature (a snapshot read: gating access is a read, so the cache is acceptable).
 * Composes with the host's permission middleware; both must pass (the licence unlocks it,
 * the user may use it).
 */
class EnsureFeatureEnabled
{
    public function __construct(private Entitlements $entitlements) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless($this->entitlements->has($feature), 403, 'This feature is not included in your plan.');

        return $next($request);
    }
}
