<?php

use Apex\Landlord\Core\Models\EmailTemplate;
use Apex\Landlord\Core\Models\Feature;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\PlanAccessCode;
use Apex\Landlord\Core\Models\Resource;
use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Support\Facades\Schema;

beforeEach(fn () => $this->artisan('migrate')->run());

test('central tables are created with the ll_ prefix; stancl and Cashier tables keep their names', function () {
    foreach (['ll_plans', 'll_features', 'll_resources', 'll_plan_feature', 'll_plan_resource', 'll_coupons',
        'll_pending_signups', 'll_email_templates', 'll_platform_metrics', 'll_platform_settings',
        'll_plan_access_codes', 'll_legal_documents', 'll_terms_acceptances', 'll_pending_downgrades',
        'tenants', 'domains', 'tenant_user_impersonation_tokens', 'subscriptions', 'subscription_items'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue("missing {$table}");
    }
    expect(Schema::hasTable('plans'))->toBeFalse();
});

test('a plan carries its feature values and resource tiers through the prefixed pivots', function () {
    $plan = Plan::create(['name' => 'Pro', 'slug' => 'pro']);
    $feature = Feature::create(['key' => 'reports', 'label' => 'Reports']);
    $resource = Resource::create(['key' => 'users', 'label' => 'Users']);

    $plan->features()->attach($feature, ['value' => '1']);
    $plan->resources()->attach($resource, ['tiers' => json_encode([['up_to' => 5, 'unit' => 0]])]);

    $plan = $plan->fresh();
    expect($plan->features->first()->pivot->value)->toBe('1')
        ->and($plan->resources->first()->key)->toBe('users')
        ->and($plan->getTable())->toBe('ll_plans');
});

test('an access code is minted for a plan and redeemable by its email only', function () {
    $code = PlanAccessCode::mint(Plan::create(['name' => 'Custom', 'slug' => 'custom', 'is_custom' => true]), ' Ann@Example.com ');

    expect($code->isRedeemable())->toBeTrue()
        ->and($code->matchesEmail('ann@example.com'))->toBeTrue()
        ->and($code->matchesEmail('bob@example.com'))->toBeFalse()
        ->and(strlen($code->code))->toBe(10)
        ->and($code->status())->toBe('active');
});

test('the default email templates are seeded, product-neutral, and never overwrite an edit', function () {
    expect(EmailTemplate::count())->toBe(14);
    expect(EmailTemplate::all()->every(fn ($t) => ! str_contains(strtolower($t->subject.$t->body), 'pando')))->toBeTrue();

    EmailTemplate::where('key', 'tenant_resumed')->update(['subject' => 'Edited']);
    EmailTemplate::where('key', 'plan_invite')->delete();
    EmailTemplate::seedMissing();

    expect(EmailTemplate::count())->toBe(14)
        ->and(EmailTemplate::where('key', 'tenant_resumed')->value('subject'))->toBe('Edited');
});

test('a tenant is stancl-backed, keeps billing and suspension as real columns', function () {
    $tenant = Tenant::create(['id' => 'acme', 'company_name' => 'Acme Ltd', 'billing_email' => 'billing@acme.test']);

    expect($tenant->stripeName())->toBe('Acme Ltd')
        ->and($tenant->stripeEmail())->toBe('billing@acme.test')
        ->and($tenant->isSuspended())->toBeFalse()
        ->and($tenant->priceTaxRates())->toBe([]);
});

test('a Terms acceptance keeps its date through the provisioning back-link and cannot be changed', function () {
    $this->travelTo('2026-07-09 23:40:52');
    $acceptance = \Apex\Landlord\Core\Models\TermsAcceptance::create([
        'email' => 'ann@acme.test', 'version' => '1.0', 'accepted_at' => now(),
    ]);

    $this->travelTo('2026-07-10 09:00:00');
    // the back-link exactly as provisioning does it: a query-builder update
    \Apex\Landlord\Core\Models\TermsAcceptance::where('email', 'ann@acme.test')->whereNull('tenant_id')->update(['tenant_id' => 'acme']);
    $acceptance->refresh()->update(['ip_address' => '10.0.0.1']);   // and an Eloquent one

    expect($acceptance->refresh()->accepted_at->toDateTimeString())->toBe('2026-07-09 23:40:52')
        ->and($acceptance->tenant_id)->toBe('acme');

    $acceptance->accepted_at = now();
    expect(fn () => $acceptance->save())->toThrow(LogicException::class);
});
