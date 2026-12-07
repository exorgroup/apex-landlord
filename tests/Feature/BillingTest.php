<?php

use Apex\Landlord\Core\Billing\BillingReports;
use Apex\Landlord\Core\Billing\CheckoutService;
use Apex\Landlord\Core\Billing\PlanChange;
use Apex\Landlord\Core\Billing\PlanMigrationService;
use Apex\Landlord\Core\Billing\ResourceBilling;
use Apex\Landlord\Core\Entitlements\ReconciliationService;
use Apex\Landlord\Core\Entitlements\SnapshotService;
use Apex\Landlord\Core\Models\EntitlementSnapshot;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Resource;
use Apex\Landlord\Core\Models\Tenant;

// Stripe API calls themselves (StripeSync, Checkout sessions, swaps) are exercised against
// Stripe test mode in the L5 acceptance run; here, everything around them.
beforeEach(function () {
    $this->artisan('migrate')->run();
    $this->artisan('migrate', ['--path' => realpath(__DIR__.'/../../database/migrations/tenant'), '--realpath' => true])->run();

    $this->plan = Plan::create(['name' => 'Pro', 'slug' => 'pro']);
    // Stripe ids are set by StripeSync, not mass-assigned.
    $this->plan->forceFill(['stripe_price_monthly_id' => 'price_base_m', 'stripe_price_annual_id' => 'price_base_y'])->save();
    $this->users = Resource::create(['key' => 'users', 'label' => 'Users']);
    $this->seats = Resource::create(['key' => 'seats', 'label' => 'Seats']);
    $this->plan->resources()->attach($this->users, [
        'tiers' => json_encode([['up_to' => 5, 'unit_price' => 0], ['up_to' => 20, 'unit_price' => 4]]),
        'stripe_price_monthly_id' => 'price_users_m', 'stripe_price_annual_id' => 'price_users_y',
    ]);
    $this->plan->resources()->attach($this->seats, ['tiers' => json_encode([['up_to' => null, 'unit_price' => 0]])]);   // unlimited free
    $this->tenant = Tenant::create(['id' => 'acme', 'plan_id' => $this->plan->id, 'billing_email' => 'billing@acme.test']);
});

test('checkout line items are the base plus each resource at its full quantity', function () {
    $items = app(CheckoutService::class)->lineItems($this->plan->fresh('resources'), 'annual', ['users' => 8, 'seats' => 0]);

    expect($items)->toBe([
        ['price' => 'price_base_y', 'quantity' => 1],
        ['price' => 'price_users_y', 'quantity' => 8],
    ]);
});

test('a Stripe subscription is mirrored into Cashier\'s tables, idempotently', function () {
    $item = fn ($id, $price, $qty) => (object) ['id' => $id, 'quantity' => $qty, 'price' => (object) ['id' => $price, 'product' => 'prod_1']];
    $stripeSub = (object) ['id' => 'sub_1', 'status' => 'active', 'items' => (object) ['data' => [
        $item('si_base', 'price_base_m', 1), $item('si_users', 'price_users_m', 8),
    ]]];

    $checkout = app(CheckoutService::class);
    $checkout->syncLocalSubscription($this->tenant, $stripeSub);
    $stripeSub->items->data = [$item('si_base', 'price_base_m', 1)];   // users item removed in Stripe
    $checkout->syncLocalSubscription($this->tenant, $stripeSub);

    $sub = $this->tenant->subscriptions()->sole();
    expect($sub->stripe_status)->toBe('active')
        ->and($sub->items()->pluck('stripe_price')->all())->toBe(['price_base_m']);
});

test('plan migration gives tenants the new free band and keeps unlimited resources unlimited', function () {
    app(SnapshotService::class)->sync($this->tenant);
    $this->tenant->run(fn () => EntitlementSnapshot::current()->update(['limits' => ['users' => 7, 'seats' => null]]));   // holds 7 users
    $before = app(PlanChange::class)->capture($this->plan);

    // the edit: users' free band rises from 5 to 10
    $this->plan->resources()->updateExistingPivot($this->users->id, ['tiers' => json_encode([['up_to' => 10, 'unit_price' => 0], ['up_to' => 20, 'unit_price' => 4]])]);
    $result = app(PlanMigrationService::class)->migrate($this->plan->fresh(), $before, ['Users pricing changed']);

    $snap = $this->tenant->run(fn () => EntitlementSnapshot::current());
    expect($result['failed'])->toBe(0)
        ->and($snap->pending_limits)->toBe(['users' => 10, 'seats' => null])     // max(new band 10, held 7); unlimited stays null
        ->and($snap->limits)->toBe(['users' => 7, 'seats' => null])               // current untouched until the boundary
        ->and($snap->pending_effective_at->isFuture())->toBeTrue();
});

test('reconciliation re-syncs a stale snapshot and reports over-licence usage', function () {
    config()->set('landlord.resources.users', Tenant::class);   // usage = tenant rows
    foreach (range(1, 6) as $i) {
        Tenant::create(['id' => "t{$i}"]);
    }
    $this->tenant->run(fn () => EntitlementSnapshot::create(['id' => 1, 'plan_id' => 999, 'limits' => []]));

    $report = app(ReconciliationService::class)->reconcile($this->tenant);

    expect($report['stale'])->toBeTrue()
        ->and($report['resynced'])->toBeTrue()
        ->and($report['over_limit'])->toBe([['resource' => 'users', 'limit' => 5, 'used' => 7, 'over_by' => 2]])
        ->and(EntitlementSnapshot::current()->plan_id)->toBe($this->plan->id);
});

test('a reduction below the free-included band is refused', function () {
    app(SnapshotService::class)->sync($this->tenant);
    expect(fn () => app(ResourceBilling::class)->apply($this->tenant, ['users' => 4]))
        ->toThrow(RuntimeException::class, 'Delete some Users in use before reducing below 5.');
});

test('an increase without a subscription needs Checkout return URLs from the caller', function () {
    expect(fn () => app(ResourceBilling::class)->apply($this->tenant, ['users' => 8]))
        ->toThrow(RuntimeException::class, 'No Checkout return URLs');
});

test('the sales report labels home-country sales from apex-locale and the configured boxes', function () {
    $classify = fn (...$args) => (new ReflectionMethod(BillingReports::class, 'classifySale'))->invoke(app(BillingReports::class), ...$args);

    expect($classify('MT', null, false, 18.0))->toBe(['key' => 'domestic', 'label' => 'Malta domestic @18%', 'box' => '18 → 23'])
        ->and($classify('DE', 'reverse_charge', true, 0.0)['key'])->toBe('eu_reverse')
        ->and($classify('FR', null, false, 20.0)['key'])->toBe('oss')
        ->and($classify('US', null, false, 0.0)['box'])->toBe('2');

    config()->set('landlord.vat.home_country', 'DE');
    expect($classify('DE', null, false, 19.0)['key'])->toBe('domestic')
        ->and($classify('MT', null, false, 18.0)['key'])->toBe('oss');
});
