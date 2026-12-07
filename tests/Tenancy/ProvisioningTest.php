<?php

use Apex\Landlord\Core\Contracts\SeedsTenant;
use Apex\Landlord\Core\Models\EntitlementSnapshot;
use Apex\Landlord\Core\Models\Feature;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Tenant;
use Apex\Landlord\Core\Tenancy\TenantProvisioner;
use Apex\Landlord\Tests\Fixtures\MarkProvisioned;
use Apex\Landlord\Tests\Fixtures\RecordingSeeder;
use Apex\Landlord\Tests\Fixtures\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->artisan('migrate')->run();   // central

    $this->plan = Plan::create(['name' => 'Starter', 'slug' => 'starter']);
    $this->plan->features()->attach(Feature::create(['key' => 'reports', 'label' => 'Reports']), ['value' => '1']);

    $this->seeder = new RecordingSeeder;
    app()->instance(SeedsTenant::class, $this->seeder);
    MarkProvisioned::$ran = [];
    config()->set('landlord.provisioning.jobs', [MarkProvisioned::class]);

    $this->data = [
        'subdomain' => 'acme', 'company_name' => 'Acme Ltd', 'plan_id' => $this->plan->id,
        'owner_name' => 'Ann Borg', 'owner_email' => 'ann@acme.test',
        'owner_password_hash' => Hash::make('secret-pass'), 'email_verified' => true,
    ];
});

test('provisioning creates the tenant database, migrates it, snapshots it and seeds the owner there', function () {
    $tenant = app(TenantProvisioner::class)->provision($this->data);

    expect(file_exists(database_path('lltest_acme.sqlite')))->toBeTrue()
        ->and($tenant->domains()->pluck('domain')->all())->toBe(['acme'])
        ->and(MarkProvisioned::$ran)->toBe(['lltest_acme.sqlite'])
        ->and($this->seeder->calls)->toBe([['seed', 'acme', 'tenant'], ['owner', 'ann@acme.test']]);

    // nothing tenant-side leaked into central
    expect(Schema::connection('testing')->hasTable('users'))->toBeFalse()
        ->and(Schema::connection('testing')->hasTable('entitlement_snapshot'))->toBeFalse();

    $tenant->run(function () {
        $owner = User::sole();
        expect(Hash::check('secret-pass', $owner->password))->toBeTrue()     // hashed once, not twice
            ->and($owner->email_verified_at)->not->toBeNull()
            ->and($owner->role)->toBe('Super Admin')
            ->and(EntitlementSnapshot::current()->plan_slug)->toBe('starter')
            ->and(EntitlementSnapshot::current()->features)->toBe(['reports' => true]);
    });

    expect(app(TenantProvisioner::class)->ownerId($tenant, 'ann@acme.test'))->toBe(1);
});

test('a failed provisioning deletes the tenant and its database', function () {
    $this->seeder->fail = true;

    expect(fn () => app(TenantProvisioner::class)->provision($this->data))
        ->toThrow(RuntimeException::class, 'seeding failed');

    expect(Tenant::find('acme'))->toBeNull()
        ->and(file_exists(database_path('lltest_acme.sqlite')))->toBeFalse();
});

test('the package adds its tenant migrations to stancl\'s paths and registers its schedule', function () {
    $paths = config('tenancy.migration_parameters.--path');
    expect($paths)->toContain(realpath(__DIR__.'/../../database/migrations/tenant'))
        ->and(config('tenancy.migration_parameters.--realpath'))->toBeTrue();

    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => $e->command)->implode(' | ');
    expect($events)->toContain('tenants:reconcile')->toContain('metrics:snapshot')->toContain('billing:apply-downgrades');
});
