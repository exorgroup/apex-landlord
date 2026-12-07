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

test('a config published by an older version is completed at boot, the host winning', function () {
    // As App1's copy from 0.1.1: no Settings route mapping or menu item, no avatar disk; one
    // mapping and one menu label of the host's own.
    $old = config('landlord');
    unset($old['routes']['landlord.settings'], $old['pages']['settings'], $old['operators']['avatar_disk']);
    $old['routes']['landlord.plans'] = 'host-plans';
    $old['nav']['items'] = array_values(array_filter($old['nav']['items'], fn ($i) => $i['key'] !== 'settings'));
    $old['nav']['items'][0]['label'] = 'Home';
    config()->set('landlord', $old);

    (new ReflectionMethod(\Apex\Landlord\LandlordServiceProvider::class, 'completePublishedConfig'))
        ->invoke(app()->getProvider(\Apex\Landlord\LandlordServiceProvider::class));

    $keys = array_column(config('landlord.nav.items'), 'key');
    expect(config('landlord.routes')['landlord.settings'])->toBe('landlord_settings')
        ->and(config('landlord.routes')['landlord.plans'])->toBe('host-plans')
        ->and(config('landlord.pages.settings'))->toBe('Landlord/Settings/Index')
        ->and(config('landlord.operators.avatar_disk'))->toBe('local')
        ->and($keys)->toContain('settings')
        ->and(count($keys))->toBe(count(array_unique($keys)))
        ->and(config('landlord.nav.items.0.label'))->toBe('Home');
});

test('nav.hide removes a menu item, the package\'s or the host\'s', function () {
    config()->set('landlord.nav.hide', ['settings', 'coupons']);

    (new ReflectionMethod(\Apex\Landlord\LandlordServiceProvider::class, 'completePublishedConfig'))
        ->invoke(app()->getProvider(\Apex\Landlord\LandlordServiceProvider::class));

    expect(array_column(config('landlord.nav.items'), 'key'))->not->toContain('settings')->not->toContain('coupons');
});
