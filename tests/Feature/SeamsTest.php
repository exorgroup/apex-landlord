<?php

use Apex\Landlord\Core\Contracts\ProvidesTenantTab;
use Apex\Landlord\Core\Entitlements\SnapshotService;
use Apex\Landlord\Core\Events\SnapshotSynced;
use Apex\Landlord\Core\Events\SubscriptionChanged;
use Apex\Landlord\Core\Events\TenantSuspended;
use Apex\Landlord\Core\Events\TenantUnsuspended;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Tenant;
use Apex\Landlord\Core\Operators\OperatorNotifier;
use Apex\Landlord\Http\Navigation;
use Apex\Landlord\Tests\Fixtures\HostTenant;
use Apex\Landlord\Tests\Fixtures\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Cashier\Cashier;

beforeEach(function () {
    config()->set('auth.providers.users.model', User::class);
    $this->loadLaravelMigrations();
    $this->artisan('migrate')->run();
    $this->artisan('migrate', ['--path' => realpath(__DIR__.'/../../database/migrations/tenant'), '--realpath' => true])->run();
    $this->artisan('apex-landlord:operator', ['email' => 'ann@example.com', '--password' => 'x'])->run();
    $this->ann = User::where('email', 'ann@example.com')->sole();
});

test('a host tenant subclass is the class the package queries and bills', function () {
    config()->set('tenancy.tenant_model', HostTenant::class);
    Cashier::useCustomerModel(Tenant::model());
    Tenant::create(['id' => 'acme', 'plan_id' => Plan::create(['name' => 'Free', 'slug' => 'free', 'is_free' => true])->id]);

    expect(Tenant::model())->toBe(HostTenant::class)
        ->and(Tenant::model()::find('acme')->hostOnly())->toBe('host:acme')
        ->and(Cashier::$customerModel)->toBe(HostTenant::class);

    config()->set('tenancy.tenant_model', \stdClass::class);   // not a landlord tenant → ignored
    expect(Tenant::model())->toBe(Tenant::class);
});

test('the lifecycle events fire: suspend, unsuspend, subscription change, snapshot sync', function () {
    Event::fake([TenantSuspended::class, TenantUnsuspended::class, SubscriptionChanged::class, SnapshotSynced::class]);
    $tenant = Tenant::create(['id' => 'acme', 'plan_id' => Plan::create(['name' => 'Free', 'slug' => 'free', 'is_free' => true])->id]);
    $this->actingAs($this->ann);

    $this->post('/tenants/acme/suspend', ['category' => 'Billing', 'reason' => 'Unpaid'])->assertSessionHas('success');
    $this->post('/tenants/acme/unsuspend')->assertSessionHas('success');
    app(OperatorNotifier::class)->changed($tenant, 'Plan changed', 'Free → Pro', 'ann@example.com');
    app(SnapshotService::class)->sync($tenant);

    Event::assertDispatched(TenantSuspended::class, fn ($e) => $e->tenant->getKey() === 'acme' && $e->category === 'Billing' && $e->by === 'ann@example.com');
    Event::assertDispatched(TenantUnsuspended::class);
    Event::assertDispatched(SubscriptionChanged::class, fn ($e) => $e->change === 'Plan changed' && $e->detail === 'Free → Pro');
    Event::assertDispatched(SnapshotSynced::class);
});

test('the console menu shows only what the operator may read, plus the host\'s items, by section', function () {
    Route::get('/releases', fn () => 'r')->name('landlord.releases.index');
    app('router')->getRoutes()->refreshNameLookups();   // a route added after boot (an app defines it at boot)
    config()->set('landlord.nav.extra', [
        ['key' => 'releases', 'label' => 'Player releases', 'icon' => 'download', 'route' => 'landlord.releases.index', 'resource' => null, 'section' => 'System'],
        ['key' => 'ghost', 'label' => 'Ghost', 'route' => 'landlord.nowhere', 'section' => 'System'],   // no such route → hidden
    ]);

    $sections = collect(Navigation::for($this->ann))->keyBy('section');
    expect($sections->keys()->all())->toBe(['', 'Tenants', 'Billing', 'Tax', 'Catalogue', 'Administration', 'System'])
        ->and(collect($sections['System']['items'])->pluck('key')->all())->toBe(['legal', 'email-templates', 'settings', 'releases']);

    $bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'x']);
    $bob->grantPermission('landlord_plans', ['read']);
    expect(collect(Navigation::for($bob))->map(fn ($s) => [$s['section'], collect($s['items'])->pluck('key')->all()])->all())
        ->toBe([['Billing', ['plans']], ['System', ['releases']]]);   // empty sections dropped

    $this->actingAs($this->ann)->get('/plans')->assertInertia(fn (Assert $page) => $page->has('landlordNav', 7));
});

test('host tabs appear on the tenant page, and a failing tab does not break it', function () {
    $ok = new class implements ProvidesTenantTab
    {
        public function key(): string { return 'displays'; }
        public function label(): string { return 'Displays'; }
        public function data(Tenant $tenant): array { return ['count' => 3, 'tenant' => $tenant->getKey()]; }
    };
    $broken = new class implements ProvidesTenantTab
    {
        public function key(): string { return 'broken'; }
        public function label(): string { return 'Broken'; }
        public function data(Tenant $tenant): array { throw new RuntimeException('tenant DB down'); }
    };
    app()->instance($ok::class, $ok);
    app()->instance($broken::class, $broken);
    config()->set('landlord.tenant.tabs', [$ok::class, $broken::class]);
    Tenant::create(['id' => 'acme']);

    $this->actingAs($this->ann)->get('/tenants/acme')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('tabs.0', ['key' => 'displays', 'label' => 'Displays', 'data' => ['count' => 3, 'tenant' => 'acme'], 'error' => null])
        ->where('tabs.1.key', 'broken')
        ->where('tabs.1.data', null)
        ->where('tabs.1.error', 'This section could not be loaded.'));
});

test('a legal document never published opens as its first version and publishes on save', function () {
    $this->actingAs($this->ann);

    $this->get('/legal/privacy/edit')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('doc.published', false)->where('doc.version', '1.0')->where('doc.title', 'Privacy Policy')->has('rules.version'));

    $this->post('/legal/privacy', ['title' => 'Privacy Policy', 'version' => '1.0', 'body' => '<p>We keep little.</p>'])
        ->assertRedirect('/legal')->assertSessionHas('success', 'Privacy Policy v1.0 published.');

    $this->get('/legal/privacy/edit')->assertInertia(fn (Assert $page) => $page->where('doc.published', true)->where('doc.body', '<p>We keep little.</p>'));
});

test('the console shares the landlord currency', function () {
    config()->set('landlord.currency', ['code' => 'gbp', 'symbol' => '£']);

    $this->actingAs($this->ann)->get('/plans')->assertInertia(fn (Assert $page) => $page
        ->where('landlordCurrency.code', 'GBP')->where('landlordCurrency.symbol', '£'));
});
