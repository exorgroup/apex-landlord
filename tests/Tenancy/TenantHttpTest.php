<?php

use Apex\Landlord\Core\Contracts\SeedsTenant;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Tenancy\TenantProvisioner;
use Apex\Landlord\Tests\Fixtures\RecordingSeeder;
use Apex\Landlord\Tests\Fixtures\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

// Real tenant databases + the package's routes on both sides: an operator on the central
// domain impersonates a tenant's owner and lands, signed in, in the tenant app.
beforeEach(function () {
    User::$billingManager = false;
    $this->loadLaravelMigrations();       // central users (the operators)
    $this->artisan('migrate')->run();
    app()->instance(SeedsTenant::class, new RecordingSeeder);

    $this->tenant = app(TenantProvisioner::class)->provision([
        'subdomain' => 'acme', 'company_name' => 'Acme Ltd',
        'plan_id' => Plan::create(['name' => 'Free', 'slug' => 'free', 'is_free' => true])->id,
        'owner_name' => 'Ann Borg', 'owner_email' => 'owner@acme.test', 'owner_password_hash' => Hash::make('x'),
    ]);
    tenancy()->end();

    $this->artisan('apex-landlord:operator', ['email' => 'ops@example.com', '--password' => 'x'])->run();
    $this->operator = User::where('email', 'ops@example.com')->sole();   // central
});

test('an operator impersonates a tenant user and lands in the tenant app, signed in', function () {
    $ownerId = app(TenantProvisioner::class)->ownerId($this->tenant, 'owner@acme.test');
    tenancy()->end();

    $redirect = $this->actingAs($this->operator)->get("http://localhost/tenants/acme/impersonate/{$ownerId}");
    $redirect->assertRedirect();
    expect($landing = $redirect->headers->get('Location'))->toStartWith('http://acme.localhost/impersonate/');

    auth()->logout();
    tenancy()->end();
    $this->get($landing)->assertRedirect('/dashboard');
    expect(auth()->id())->toBe($ownerId)
        ->and(tenant()?->getTenantKey())->toBe('acme');
});

test('the tenant Billing page renders on the tenant subdomain', function () {
    $ownerId = app(TenantProvisioner::class)->ownerId($this->tenant, 'owner@acme.test');
    $owner = $this->tenant->run(fn () => User::find($ownerId));
    tenancy()->end();

    $this->actingAs($owner)->get('http://acme.localhost/billing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Billing/Index'));
});

test('after a failed checkout the Billing page tells the customer (U15-14)', function () {
    $ownerId = app(TenantProvisioner::class)->ownerId($this->tenant, 'owner@acme.test');
    $owner = $this->tenant->run(fn () => User::find($ownerId));
    tenancy()->end();

    $this->actingAs($owner)->get('http://acme.localhost/billing?checkout=failed')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('checkoutNotice', fn (string $m) => str_contains($m, 'Free plan for now')));

    $this->actingAs($owner)->get('http://acme.localhost/billing')
        ->assertInertia(fn (Assert $page) => $page->where('checkoutNotice', null));
});

test('the tenants list reads usage through landlord.resources, and the page offers plans from their tiers', function () {
    config()->set('landlord.resources', ['users' => User::class]);   // counted inside each tenant's database
    $plan = Plan::create(['name' => 'Starter', 'slug' => 'starter', 'is_published' => true, 'base_price_monthly' => 19, 'base_price_annual' => 190]);
    $users = \Apex\Landlord\Core\Models\Resource::create(['key' => 'users', 'label' => 'Users', 'unit' => 'users']);
    $plan->resources()->attach($users->id, ['tiers' => json_encode([['up_to' => 5, 'unit_price' => 0], ['up_to' => 25, 'unit_price' => 4]])]);

    $this->actingAs($this->operator)->get('http://localhost/tenants')->assertInertia(fn (Assert $page) => $page
        ->where('tenants.data.0.id', 'acme')
        ->where('tenants.data.0.ok', true)
        ->where('tenants.data.0.usage.users', 1)            // the owner, in the tenant database
        ->has('rules.store.subdomain')->has('rules.suspend.reason'));

    $this->get('http://localhost/tenants/acme')->assertInertia(fn (Assert $page) => $page
        ->where('db.users', 1)
        ->where('resourceLabels.users', 'Users')
        ->where('plans.0.resources.0.included', 5)   // the free first tier (the pivot `base` column is gone)
        ->where('plans.0.resources.0.max', 25)
        ->has('countries')->has('rules.subscribe.country'));
});

test('provisioning from the console shows the owner\'s one-time password once, apart from the message', function () {
    $plan = Plan::create(['name' => 'Starter', 'slug' => 'starter', 'is_published' => true, 'base_price_monthly' => 19, 'base_price_annual' => 190]);

    $this->actingAs($this->operator)->post('http://localhost/tenants', [
        'company_name' => 'Beta Ltd', 'subdomain' => 'beta', 'plan_id' => $plan->id,
        'owner_name' => 'Bea', 'owner_email' => 'bea@beta.test',
    ])->assertRedirect('http://localhost/tenants/beta')->assertSessionHas('success', 'Tenant "beta" provisioned.');
    tenancy()->end();

    $this->get('http://localhost/tenants/beta')->assertInertia(fn (Assert $page) => $page
        ->where('landlordOwnerPassword.email', 'bea@beta.test')
        ->where('landlordOwnerPassword.password', fn ($p) => strlen($p) === 12));
    tenancy()->end();

    $this->get('http://localhost/tenants/beta')->assertInertia(fn (Assert $page) => $page->where('landlordOwnerPassword', null));
    \Apex\Landlord\Core\Models\Tenant::find('beta')?->delete();
});

test('the Billing page gives the owner the details form\'s rules, countries and the limits\' labels', function () {
    $ownerId = app(TenantProvisioner::class)->ownerId($this->tenant, 'owner@acme.test');
    $owner = $this->tenant->run(fn () => User::find($ownerId));
    tenancy()->end();
    \Apex\Landlord\Core\Models\Resource::create(['key' => 'users', 'label' => 'Seats', 'unit' => 'users']);
    User::$billingManager = true;   // what a host decides (Pando: its Super Admin)

    $this->actingAs($owner)->get('http://acme.localhost/billing')->assertInertia(fn (Assert $page) => $page
        ->where('canManage', true)
        ->has('rules.country')
        ->has('countries.0.value')
        ->where('plan.labels.users', 'Seats'));
});

test('saving billing details when Stripe fails says so instead of a server error', function () {
    $ownerId = app(TenantProvisioner::class)->ownerId($this->tenant, 'owner@acme.test');
    $owner = $this->tenant->run(fn () => User::find($ownerId));
    tenancy()->end();
    User::$billingManager = true;

    $this->actingAs($owner)->from('http://acme.localhost/billing')->put('http://acme.localhost/billing', ['country' => 'MT'])
        ->assertRedirect('http://acme.localhost/billing')
        ->assertSessionHas('error', 'We couldn’t save your billing details — please try again or contact us.');
    // tenancy()->central() does not re-initialise when its callback throws, and the controller then
    // points the default connection back at the tenant itself (for the session write). The test's
    // clean-up runs centrally, so switch back as a new request would.
    app(\Stancl\Tenancy\Database\DatabaseManager::class)->reconnectToCentral();
});
