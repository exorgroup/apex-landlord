<?php

use Apex\Autentica\Core\Models\SystemResource;
use Apex\Landlord\Core\Models\EntitlementSnapshot;
use Apex\Landlord\Core\Operators\LandlordResources;
use Apex\Landlord\Tenancy\TenancyWiring;
use Apex\Landlord\Tests\Fixtures\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config()->set('auth.providers.users.model', User::class);
    $this->loadLaravelMigrations();       // the host's central users table
    $this->artisan('migrate')->run();     // + autentica's Core tables + the landlord resources

    Route::middleware('landlord.gate')->group(function () {
        Route::get('/t/plans', fn () => 'plans')->name('landlord.plans.index');
        Route::delete('/t/plans/1', fn () => 'gone')->name('landlord.plans.destroy');
        Route::post('/t/tenants/acme/impersonate', fn () => 'as acme')->name('landlord.tenants.impersonate');
        Route::get('/t/secret', fn () => 'leak')->name('landlord.secret');     // NOT in landlord.routes
    });
});

test('the landlord resources are registered in autentica on migrate', function () {
    expect(SystemResource::where('identifier', LandlordResources::MODULE)->value('type'))->toBe('module')
        ->and(SystemResource::whereIn('identifier', array_keys(LandlordResources::RESOURCES))->count())->toBe(count(LandlordResources::RESOURCES));
});

test('the operator command creates a Landlord Administrator with every landlord permission', function () {
    $this->artisan('apex-landlord:operator', ['email' => 'Ann@Example.com', '--password' => 'secret-pass'])->assertSuccessful();

    $ann = User::where('email', 'ann@example.com')->sole();
    expect($ann->belongsToGroup(LandlordResources::ADMIN_GROUP))->toBeTrue()
        ->and($ann->hasPermission('landlord_plans', 'delete'))->toBeTrue()
        ->and($ann->hasPermission('landlord_tenants', 'impersonate'))->toBeTrue()
        ->and($ann->hasPermission('landlord_sales_report', 'print'))->toBeTrue()
        ->and(config('autentica.permissions.protected_groups'))->toContain(LandlordResources::ADMIN_GROUP);

    // idempotent: running it again changes nothing and still succeeds
    $this->artisan('apex-landlord:operator', ['email' => 'ann@example.com'])->assertSuccessful();
    expect(User::count())->toBe(1);
});

test('the gate maps route → resource → action and refuses everything else', function () {
    $this->artisan('apex-landlord:operator', ['email' => 'ann@example.com', '--password' => 'x'])->run();
    $ann = User::where('email', 'ann@example.com')->sole();
    $bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'x']);
    $bob->grantPermission('landlord_plans', ['read']);   // may see plans, nothing else

    $this->actingAs($ann)->get('/t/plans')->assertOk();
    $this->actingAs($ann)->delete('/t/plans/1')->assertOk();
    $this->actingAs($ann)->post('/t/tenants/acme/impersonate')->assertOk();    // custom action via landlord.actions
    $this->actingAs($ann)->get('/t/secret')->assertForbidden();               // unmapped → refused, even for an admin

    $this->actingAs($bob)->get('/t/plans')->assertOk();
    $this->actingAs($bob)->delete('/t/plans/1')->assertForbidden();
    $this->actingAs($bob)->post('/t/tenants/acme/impersonate')->assertForbidden();
});

test('a guest is refused', function () {
    $this->get('/t/plans')->assertForbidden();
});

test('autentica\'s permission cache is scoped per context, so central and tenant user #1 never share it', function () {
    TenancyWiring::scopeAuthCache('acme');
    expect(config('autentica.permissions.cache.prefix'))->toBe('autentica_permissions.t.acme')
        ->and(config('autentica.permissions.cache.tag'))->toBe('autentica_permissions.t.acme');

    TenancyWiring::scopeAuthCache(null);
    expect(config('autentica.permissions.cache.prefix'))->toBe('autentica_permissions.central');
});

test('the feature gate follows the tenant\'s snapshot', function () {
    $this->artisan('migrate', ['--path' => realpath(__DIR__.'/../../database/migrations/tenant'), '--realpath' => true])->run();
    EntitlementSnapshot::create(['id' => 1, 'features' => ['reports' => true]]);
    Route::middleware('landlord.feature:reports')->get('/t/reports', fn () => 'ok');
    Route::middleware('landlord.feature:adverts')->get('/t/adverts', fn () => 'no');

    $this->get('/t/reports')->assertOk();
    $this->get('/t/adverts')->assertForbidden();
});
