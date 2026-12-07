<?php

namespace Apex\Landlord\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `landlord.tenant-active`: a suspended tenant is sent to its Billing page (which shows the
 * reason and invoices). Billing and logout stay reachable so the owner can resolve it. Runs
 * after tenancy is initialised, so tenant() is the current tenant.
 */
class EnsureTenantActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = tenant();

        if ($tenant && $tenant->isSuspended() && ! $request->routeIs('billing.*', 'logout')) {
            return redirect()->route('billing.index');
        }

        return $next($request);
    }
}
