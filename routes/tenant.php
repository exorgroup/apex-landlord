<?php

use Apex\Landlord\Http\Controllers\Tenant\BillingController;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Features\UserImpersonation;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
| Tenant-side landlord routes, on the tenant's subdomain: the operator's impersonation
| landing and the tenant's Billing page. The host may add its own middleware to the
| authenticated group with `landlord.tenant_middleware` (Pando: its `active` check).
*/

Route::middleware(['web', InitializeTenancyBySubdomain::class, PreventAccessFromCentralDomains::class])->group(function () {
    Route::get('/impersonate/{token}', fn (string $token) => UserImpersonation::makeResponse($token))->name('impersonate');

    // Billing stays reachable for a suspended tenant (landlord.tenant-active sends them here).
    Route::middleware(array_merge(['auth'], (array) config('landlord.tenant_middleware', [])))->group(function () {
        Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
        Route::put('billing', [BillingController::class, 'update'])->name('billing.update');
        Route::post('billing/resources/preview', [BillingController::class, 'resourcesPreview'])->name('billing.resources.preview');
        Route::post('billing/resources', [BillingController::class, 'resourcesUpdate'])->name('billing.resources.update');
        Route::get('billing/resources/checkout/success', [BillingController::class, 'resourcesCheckoutSuccess'])->name('billing.resources.checkout.success');
        Route::get('billing/resources/checkout/cancel', [BillingController::class, 'resourcesCheckoutCancel'])->name('billing.resources.checkout.cancel');
    });
});
