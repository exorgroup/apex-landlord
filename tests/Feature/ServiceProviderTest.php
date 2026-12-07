<?php

use Apex\Landlord\Core\Models\Model;

test('the config is merged with the ll_ default prefix', function () {
    expect(config('landlord.table_prefix'))->toBe('ll_');
});

test('a model table carries the prefix, once', function () {
    $plan = new class extends Model
    {
        protected $table = 'plans';
    };
    $already = new class extends Model
    {
        protected $table = 'll_plans';
    };

    expect($plan->getTable())->toBe('ll_plans')
        ->and($already->getTable())->toBe('ll_plans');
});

test('an empty prefix keeps existing unprefixed tables (Pando)', function () {
    config()->set('landlord.table_prefix', '');

    expect(Model::prefixed('plans'))->toBe('plans');
});

test('landlord routes are merged into the host gate map per key, the host winning', function () {
    config()->set('autentica.routes', ['landlord.plans' => 'host-plans']);
    config()->set('landlord.routes', ['landlord.plans' => 'plans', 'landlord.coupons' => 'coupons']);

    (new ReflectionMethod(\Apex\Landlord\LandlordServiceProvider::class, 'contributeGateMap'))
        ->invoke(app()->getProvider(\Apex\Landlord\LandlordServiceProvider::class));

    expect(config('autentica.routes'))->toBe(['landlord.plans' => 'host-plans', 'landlord.coupons' => 'coupons']);
});

test('the install command publishes the config', function () {
    $published = config_path('landlord.php');

    try {
        $this->artisan('apex-landlord:install')->assertSuccessful();
        expect(file_exists($published))->toBeTrue();
    } finally {
        // Testbench's app skeleton is shared by every test: a published copy left behind would
        // override the package defaults in every later run.
        @unlink($published);
    }
});
