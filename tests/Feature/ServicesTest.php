<?php

use Apex\Landlord\Core\Billing\GraduatedPricing;
use Apex\Landlord\Core\Billing\PlanChange;
use Apex\Landlord\Core\Billing\PricingCatalog;
use Apex\Landlord\Core\Contracts\ExtendsSnapshot;
use Apex\Landlord\Core\Entitlements\Entitlements;
use Apex\Landlord\Core\Entitlements\SnapshotService;
use Apex\Landlord\Core\Entitlements\StoragePool;
use Apex\Landlord\Core\Mail\TemplatedMail;
use Apex\Landlord\Core\Mail\TemplatedMailable;
use Apex\Landlord\Core\Models\EntitlementSnapshot;
use Apex\Landlord\Core\Models\Feature;
use Apex\Landlord\Core\Models\PendingDowngrade;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\PlatformSetting;
use Apex\Landlord\Core\Models\Resource;
use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Support\Facades\Mail;

// One in-memory database stands in for central AND the tenant here: build() and the
// Entitlements reads are exercised directly. The real cross-database sync() (inside
// $tenant->run()) is covered with the tenancy wiring in slice 4.
beforeEach(function () {
    $this->artisan('migrate')->run();
    $this->artisan('migrate', ['--path' => realpath(__DIR__.'/../../database/migrations/tenant'), '--realpath' => true])->run();

    $this->pro = Plan::create(['name' => 'Pro', 'slug' => 'pro', 'is_published' => true, 'base_price_monthly' => 20]);
    $this->reports = Feature::create(['key' => 'reports', 'label' => 'Reports']);
    $this->cadence = Feature::create(['key' => 'cadence', 'label' => 'Cadence', 'type' => 'number', 'unit' => 's']);
    $this->users = Resource::create(['key' => 'users', 'label' => 'Users']);
    $this->storage = Resource::create(['key' => 'storage', 'label' => 'Storage', 'unit' => 'GB']);
    Resource::create(['key' => 'areas', 'label' => 'Areas']);   // not offered by Pro

    $this->pro->features()->attach($this->reports, ['value' => '1']);
    $this->pro->features()->attach($this->cadence, ['value' => '30']);
    $this->pro->resources()->attach($this->users, ['tiers' => json_encode([['up_to' => 5, 'unit_price' => 0], ['up_to' => 20, 'unit_price' => 4]])]);
    $this->pro->resources()->attach($this->storage, ['tiers' => json_encode([['up_to' => 2, 'unit_price' => 0], ['up_to' => null, 'unit_price' => 1]])]);

    $this->tenant = Tenant::create(['id' => 'acme', 'plan_id' => $this->pro->id]);
});

test('graduated pricing bills each unit in its own band', function () {
    $tiers = [['up_to' => 5, 'unit_price' => 0], ['up_to' => 20, 'unit_price' => 4]];

    expect(GraduatedPricing::price($tiers, 3))->toBe(0)
        ->and(GraduatedPricing::price($tiers, 8))->toBe(1200)
        ->and(GraduatedPricing::included($tiers))->toBe(5)
        ->and(GraduatedPricing::cap($tiers))->toBe(20)
        ->and(GraduatedPricing::included([['up_to' => null, 'unit_price' => 0]]))->toBeNull();
});

test('a plan edit is described in the configured currency', function () {
    config()->set('landlord.currency.symbol', '£');
    $changes = app(PlanChange::class);
    $before = $changes->capture($this->pro);

    $this->pro->update(['base_price_monthly' => 25]);
    $this->pro->features()->updateExistingPivot($this->cadence->id, ['value' => '10']);

    $diff = $changes->diff($before, $this->pro->fresh());
    expect($diff)->toContain('Monthly price: £20.00 → £25.00')
        ->toContain('Cadence: 30 s → 10 s')
        ->and($changes->affectsPrice($diff))->toBeTrue();
});

test('public pricing lists published plans with only the resources they offer', function () {
    Plan::create(['name' => 'Hidden', 'slug' => 'hidden']);
    PricingCatalog::flush();

    $plans = PricingCatalog::plans();
    expect($plans)->toHaveCount(1)
        ->and(collect($plans[0]['resources'])->pluck('key')->all())->toBe(['storage', 'users'])
        ->and(collect($plans[0]['feats'])->firstWhere('key', 'cadence')['value'])->toBe(30);
});

test('the snapshot resolves features, limits, kill switch, unoffered resources and pending downgrades', function () {
    Feature::where('key', 'reports')->update(['globally_enabled' => false]);
    PendingDowngrade::create(['tenant_id' => 'acme', 'resource_key' => 'users', 'target_qty' => 3, 'effective_at' => now()->addMonth()]);

    $snap = app(SnapshotService::class)->build($this->tenant);

    expect($snap['plan_slug'])->toBe('pro')
        ->and($snap['features'])->toBe(['cadence' => 30])                  // reports killed globally
        ->and($snap['limits'])->toBe(['users' => 3, 'storage' => 2, 'areas' => 0])
        ->and($snap['storage_unit'])->toBe('GB')
        ->and($snap['status'])->toBe('none');
});

test('host extensions carry their own data in the snapshot extras', function () {
    $ext = new class implements ExtendsSnapshot
    {
        public static array $applied = [];

        public function build(Tenant $tenant): array
        {
            return ['baseline' => ['mfa' => true, 'tenant' => $tenant->getKey()]];
        }

        public function apply(array $extras): void
        {
            self::$applied = $extras;
        }
    };
    app()->instance($ext::class, $ext);
    config()->set('landlord.snapshot.extensions', [$ext::class]);

    expect(app(SnapshotService::class)->build($this->tenant)['extras'])
        ->toBe(['baseline' => ['mfa' => true, 'tenant' => 'acme']]);
});

test('entitlements answer has / limit / allowsAnother from the snapshot', function () {
    EntitlementSnapshot::create(['id' => 1, 'features' => ['cadence' => 30], 'limits' => ['users' => 2, 'areas' => 0, 'storage' => null]]);
    config()->set('landlord.resources.users', Tenant::class);   // any model: its row count is the usage (1 tenant)

    $e = app(Entitlements::class);
    expect($e->has('cadence'))->toBeTrue()
        ->and($e->has('reports'))->toBeFalse()
        ->and($e->value('cadence'))->toBe(30)
        ->and($e->limit('storage'))->toBeNull()
        ->and($e->used('users'))->toBe(1)
        ->and($e->allowsAnother('users'))->toBeTrue()
        ->and($e->allowsAnother('users', 2))->toBeFalse()
        ->and($e->remaining('users'))->toBe(1);
});

test('the storage pool refuses an oversell and alerts the operators once at 85%', function () {
    Mail::fake();
    config()->set('landlord.operators.emails', ['ops@example.com']);
    config()->set('landlord.storage', ['resource' => 'storage']);
    PlatformSetting::set('storage_pool_mb', 2);    // acme already reserves its 2 included

    $pool = app(StoragePool::class);
    expect($pool->committedMb())->toBe(2)
        ->and($pool->denyForSale(1))->not->toBeNull()
        ->and($pool->denyForSale(1, 'acme'))->toBeNull();

    $pool->checkAndAlert();
    $pool->checkAndAlert();
    Mail::assertSent(TemplatedMailable::class, 1);
    Mail::assertSent(TemplatedMailable::class, fn ($m) => $m->hasTo('ops@example.com'));
});

test('a templated email gets the app name and escapes values', function () {
    Mail::fake();
    config()->set('landlord.branding.name', 'Acme Cloud');

    app(TemplatedMail::class)->send('tenant_resumed', 'ann@acme.test', ['owner_name' => '<b>Ann</b>', 'tenant' => 'acme']);

    Mail::assertSent(TemplatedMailable::class, function (TemplatedMailable $m) {
        return $m->subjectLine === 'Your Acme Cloud workspace is active again'
            && str_contains($m->bodyHtml, '&lt;b&gt;Ann&lt;/b&gt;')
            && str_contains($m->render(), 'Acme Cloud');
    });
});
