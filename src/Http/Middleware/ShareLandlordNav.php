<?php

namespace Apex\Landlord\Http\Middleware;

use Apex\Landlord\Http\Navigation;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** `landlord.share`: the console menu (Navigation) as the `landlordNav` page prop, lazily. */
class ShareLandlordNav
{
    public function handle(Request $request, Closure $next): Response
    {
        Inertia::share('landlordNav', fn () => Navigation::for($request->user()));
        // After a plan edit that affects subscribers: the offer to migrate them (one request only, a flash).
        Inertia::share('landlordMigration', fn () => $request->session()->get('migration'));
        // After provisioning: the owner's one-time password (one request only, a flash).
        Inertia::share('landlordOwnerPassword', fn () => $request->session()->get('owner_password'));
        Inertia::share('landlordCurrency', fn () => [
            'code' => strtoupper((string) config('landlord.currency.code')),
            'symbol' => config('landlord.currency.symbol'),
        ]);
        Inertia::share('landlordBranding', fn () => [
            'name' => config('landlord.branding.name'),
            'logo_url' => config('landlord.branding.logo_url'),
        ]);

        return $next($request);
    }
}
