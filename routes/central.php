<?php

use Apex\Landlord\Http\Controllers\Landlord\AuthController;
use Apex\Landlord\Http\Controllers\Landlord\CouponController;
use Apex\Landlord\Http\Controllers\Landlord\DashboardController;
use Apex\Landlord\Http\Controllers\Landlord\EmailTemplateController;
use Apex\Landlord\Http\Controllers\Landlord\FeatureController;
use Apex\Landlord\Http\Controllers\Landlord\InvoiceController;
use Apex\Landlord\Http\Controllers\Landlord\LegalDocumentController;
use Apex\Landlord\Http\Controllers\Landlord\PasswordResetController;
use Apex\Landlord\Http\Controllers\Landlord\PlanController;
use Apex\Landlord\Http\Controllers\Landlord\ResourceController;
use Apex\Landlord\Http\Controllers\Landlord\SalesReportController;
use Apex\Landlord\Http\Controllers\Landlord\SignupController;
use Apex\Landlord\Http\Controllers\Landlord\SubscriptionController;
use Apex\Landlord\Http\Controllers\Landlord\TenantController;
use Apex\Landlord\Http\Controllers\Landlord\SettingsController;
use Apex\Landlord\Http\Controllers\Landlord\UserController;
use Apex\Landlord\Http\Controllers\LegalController;
use Illuminate\Support\Facades\Route;

/*
| Central (landlord) routes. The public legal pages are on EVERY central domain; the console,
| operator auth and signup on the PRIMARY one (first of tenancy.central_domains). Every
| authenticated console route is behind `landlord.gate` (apex-autentica, fails closed).
| Route names and paths are Pando's, so its current screens keep working.
*/

$centralDomains = (array) config('tenancy.central_domains', ['localhost']);

Route::middleware('web')->group(function () use ($centralDomains) {
    // Public legal pages, unnamed (named routes cannot repeat per domain); linked by path.
    foreach ($centralDomains as $domain) {
        Route::domain($domain)->group(function () {
            Route::get('legal/terms', [LegalController::class, 'show'])->defaults('key', 'terms');
            Route::get('legal/privacy', [LegalController::class, 'show'])->defaults('key', 'privacy');
            Route::get('legal/acceptable-use', [LegalController::class, 'show'])->defaults('key', 'aup');
            Route::get('legal/dpa', [LegalController::class, 'show'])->defaults('key', 'dpa');
        });
    }

    // landlord.share: the menu + branding, also on the signed-out pages (empty menu for a guest).
    Route::domain($centralDomains[0] ?? 'localhost')->middleware('landlord.share')->group(function () {
        // Operator auth (the shared `web` guard → central users).
        Route::get('login', [AuthController::class, 'create'])->name('landlord.login');
        Route::post('login', [AuthController::class, 'store'])->middleware('throttle:10,1');

        Route::middleware('guest')->group(function () {
            Route::get('operator/forgot-password', [PasswordResetController::class, 'request'])->name('landlord.password.request');
            Route::post('operator/forgot-password', [PasswordResetController::class, 'email'])->name('landlord.password.email');
            Route::get('operator/reset-password/{token}', [PasswordResetController::class, 'create'])->name('landlord.password.reset');
            Route::post('operator/reset-password', [PasswordResetController::class, 'store'])->name('landlord.password.store');
        });

        // Self-serve signup: verify before provisioning; throttled.
        Route::get('signup', [SignupController::class, 'create'])->name('signup');
        Route::post('signup', [SignupController::class, 'store'])->middleware('throttle:8,1')->name('signup.store');   // not precognitive: live checks would spend the throttle
        Route::get('signup/sent', [SignupController::class, 'sent'])->name('signup.sent');
        Route::get('signup/verify/{token}', [SignupController::class, 'verify'])->middleware('throttle:20,1')->name('signup.verify');
        Route::get('signup/checkout/{tenant}/success', [SignupController::class, 'checkoutSuccess'])->name('signup.checkout.success');
        Route::get('signup/checkout/{tenant}/cancel', [SignupController::class, 'checkoutCancel'])->name('signup.checkout.cancel');
        // A private plan revealed by a 10-character access code (never shadows the routes above).
        Route::get('signup/{code}', [SignupController::class, 'createWithCode'])->where('code', '[A-Za-z0-9]{10}')->name('signup.code');
        Route::post('signup/{code}/resolve', [SignupController::class, 'resolveCode'])
            ->where('code', '[A-Za-z0-9]{10}')->middleware('throttle:20,1')->name('signup.code.resolve');

        Route::middleware('auth')->group(function () {
            Route::post('logout', [AuthController::class, 'destroy'])->name('landlord.logout');

            Route::middleware('landlord.gate')->group(function () {
                Route::get('dashboard', [DashboardController::class, 'index'])->name('landlord.dashboard');

                Route::get('tenants', [TenantController::class, 'index'])->name('landlord.tenants.index');
                Route::post('tenants', [TenantController::class, 'store'])->middleware('precognitive')->name('landlord.tenants.store');
                Route::get('tenants/{tenant}', [TenantController::class, 'show'])->name('landlord.tenants.show');
                Route::delete('tenants/{tenant}', [TenantController::class, 'destroy'])->name('landlord.tenants.destroy');
                Route::post('tenants/{tenant}/suspend', [TenantController::class, 'suspend'])->name('landlord.tenants.suspend');
                Route::post('tenants/{tenant}/unsuspend', [TenantController::class, 'unsuspend'])->name('landlord.tenants.unsuspend');
                // GET so it can be a target="_blank" link; mints a one-time token, then redirects.
                Route::get('tenants/{tenant}/impersonate/{user}', [TenantController::class, 'impersonate'])->name('landlord.tenants.impersonate');
                Route::post('tenants/{tenant}/subscribe', [TenantController::class, 'subscribe'])->name('landlord.tenants.subscribe');
                Route::post('tenants/{tenant}/cancel', [TenantController::class, 'cancel'])->name('landlord.tenants.cancel');
                Route::post('tenants/{tenant}/resume', [TenantController::class, 'resume'])->name('landlord.tenants.resume');
                Route::put('tenants/{tenant}/report-email', [TenantController::class, 'updateReportEmail'])->name('landlord.tenants.report-email');

                Route::get('plans', [PlanController::class, 'index'])->name('landlord.plans.index');
                Route::post('plans', [PlanController::class, 'store'])->middleware('precognitive')->name('landlord.plans.store');
                Route::put('plans/{plan}', [PlanController::class, 'update'])->middleware('precognitive')->name('landlord.plans.update');
                Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->name('landlord.plans.destroy');
                Route::post('plans/sync-stripe', [PlanController::class, 'syncStripe'])->name('landlord.plans.sync-stripe');
                Route::post('plans/{plan}/migrate', [PlanController::class, 'migrate'])->name('landlord.plans.migrate');
                Route::get('plans/{plan}/access-codes', [PlanController::class, 'accessCodes'])->name('landlord.plans.access-codes.index');
                Route::post('plans/{plan}/access-codes', [PlanController::class, 'storeAccessCode'])->name('landlord.plans.access-codes.store');
                Route::post('access-codes/{code}/resend', [PlanController::class, 'resendAccessCode'])->name('landlord.plans.access-codes.resend');
                Route::post('access-codes/{code}/revoke', [PlanController::class, 'revokeAccessCode'])->name('landlord.plans.access-codes.revoke');

                Route::get('legal', [LegalDocumentController::class, 'index'])->name('landlord.legal.index');
                Route::get('legal/{key}/edit', [LegalDocumentController::class, 'edit'])->name('landlord.legal.edit');
                Route::post('legal/{key}', [LegalDocumentController::class, 'save'])->middleware('precognitive')->name('landlord.legal.save');

                Route::get('subscriptions', [SubscriptionController::class, 'index'])->name('landlord.subscriptions.index');
                Route::get('invoices', [InvoiceController::class, 'index'])->name('landlord.invoices.index');
                Route::get('sales-report', [SalesReportController::class, 'index'])->name('landlord.sales-report.index');
                Route::get('sales-report/export', [SalesReportController::class, 'export'])->name('landlord.sales-report.export');

                Route::get('coupons', [CouponController::class, 'index'])->name('landlord.coupons.index');
                Route::post('coupons', [CouponController::class, 'store'])->middleware('precognitive')->name('landlord.coupons.store');
                Route::put('coupons/{coupon}', [CouponController::class, 'update'])->middleware('precognitive')->name('landlord.coupons.update');
                Route::post('coupons/{coupon}/toggle', [CouponController::class, 'toggle'])->name('landlord.coupons.toggle');
                Route::delete('coupons/{coupon}', [CouponController::class, 'destroy'])->name('landlord.coupons.destroy');

                Route::get('catalog/features', [FeatureController::class, 'index'])->name('landlord.features.index');
                Route::post('catalog/features', [FeatureController::class, 'store'])->middleware('precognitive')->name('landlord.features.store');
                Route::put('catalog/features/{feature}', [FeatureController::class, 'update'])->middleware('precognitive')->name('landlord.features.update');
                Route::delete('catalog/features/{feature}', [FeatureController::class, 'destroy'])->name('landlord.features.destroy');
                Route::post('catalog/features/{feature}/toggle', [FeatureController::class, 'toggle'])->name('landlord.features.toggle');

                Route::get('catalog/resources', [ResourceController::class, 'index'])->name('landlord.resources.index');
                Route::post('catalog/resources', [ResourceController::class, 'store'])->middleware('precognitive')->name('landlord.resources.store');
                Route::put('catalog/resources/{resource}', [ResourceController::class, 'update'])->middleware('precognitive')->name('landlord.resources.update');
                Route::delete('catalog/resources/{resource}', [ResourceController::class, 'destroy'])->name('landlord.resources.destroy');

                Route::get('email-templates', [EmailTemplateController::class, 'index'])->name('landlord.email-templates.index');
                Route::put('email-templates/{emailTemplate}', [EmailTemplateController::class, 'update'])->middleware('precognitive')->name('landlord.email-templates.update');

                Route::get('users', [UserController::class, 'index'])->name('landlord.users.index');
                Route::post('users', [UserController::class, 'store'])->middleware('precognitive')->name('landlord.users.store');
                Route::put('users/{user}', [UserController::class, 'update'])->middleware('precognitive')->name('landlord.users.update');
                Route::delete('users/{user}', [UserController::class, 'destroy'])->name('landlord.users.destroy');
                Route::post('users/{user}/block', [UserController::class, 'toggleBlock'])->name('landlord.users.block');
                Route::post('users/{user}/send-reset', [UserController::class, 'sendPasswordReset'])->name('landlord.users.send-reset');
                Route::get('users/{user}/avatar', [UserController::class, 'avatar'])->name('landlord.users.avatar');

                Route::get('settings', [SettingsController::class, 'index'])->name('landlord.settings.index');
                Route::put('settings', [SettingsController::class, 'update'])->middleware('precognitive')->name('landlord.settings.update');
            });
        });
    });
});
