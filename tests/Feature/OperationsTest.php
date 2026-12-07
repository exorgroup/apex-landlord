<?php

use Apex\Landlord\Core\Contracts\CollectsMetrics;
use Apex\Landlord\Core\Jobs\NotifyOperators;
use Apex\Landlord\Core\Mail\TemplatedMailable;
use Apex\Landlord\Core\Metrics\MetricsService;
use Apex\Landlord\Core\Models\EntitlementSnapshot;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\PlatformMetric;
use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->artisan('migrate')->run();
    $this->artisan('migrate', ['--path' => realpath(__DIR__.'/../../database/migrations/tenant'), '--realpath' => true])->run();
});

test('the daily metrics row carries the host collectors\' counts, and a failing collector is skipped', function () {
    $displays = new class implements CollectsMetrics
    {
        public function today(): array
        {
            return ['active_displays' => 42];
        }
    };
    $broken = new class implements CollectsMetrics
    {
        public function today(): array
        {
            throw new RuntimeException('tenant DB down');
        }
    };
    app()->instance($displays::class, $displays);
    app()->instance($broken::class, $broken);
    config()->set('landlord.metrics.collectors', [$broken::class, $displays::class]);
    Tenant::create(['id' => 'acme', 'plan_id' => Plan::create(['name' => 'Free', 'slug' => 'free', 'is_free' => true])->id]);

    $row = app(MetricsService::class)->snapshot();

    expect($row->tenants)->toBe(1)
        ->and($row->free_subs)->toBe(1)
        ->and($row->extras)->toBe(['active_displays' => 42])
        ->and(app(MetricsService::class)->series(now()->subDay(), now())[0]['active_displays'])->toBe(42);

    app(MetricsService::class)->backfill(3);
    expect(PlatformMetric::count())->toBe(4);
});

test('operator notifications go to every address the directory names', function () {
    Mail::fake();
    config()->set('landlord.operators.emails', ['ops@example.com', 'cto@example.com', 'ops@example.com']);

    NotifyOperators::dispatchSync('operator_tenant_changed', ['tenant' => 'acme', 'change' => 'Plan changed', 'detail' => 'Free → Pro', 'actor' => 'ann']);

    Mail::assertSent(TemplatedMailable::class, 2);
    Mail::assertSent(TemplatedMailable::class, fn ($m) => $m->subjectLine === 'Plan changed: acme');
});

test('the commands snapshot one tenant, reconcile and sync without touching Stripe when there is nothing to sync', function () {
    $plan = Plan::create(['name' => 'Free', 'slug' => 'free', 'is_free' => true]);
    Tenant::create(['id' => 'acme', 'plan_id' => $plan->id]);

    $this->artisan('tenants:snapshot', ['tenant' => 'acme'])->assertSuccessful();
    expect(EntitlementSnapshot::current()->plan_slug)->toBe('free');

    $this->artisan('tenants:snapshot', ['tenant' => 'nope'])->assertFailed();
    $this->artisan('tenants:reconcile', ['--no-fix' => true])->assertSuccessful();
    $this->artisan('billing:apply-downgrades')->assertSuccessful();
    $this->artisan('metrics:snapshot')->assertSuccessful();
});
