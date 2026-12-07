<?php

use Apex\Landlord\Core\Entitlements\Entitlements;
use Apex\Landlord\Core\Entitlements\SnapshotService;
use Apex\Landlord\Core\Events\LicenceLapsed;
use Apex\Landlord\Core\Events\LicencePaymentFailed;
use Apex\Landlord\Core\Events\LicenceRestored;
use Apex\Landlord\Core\Licence\LicenceService;
use Apex\Landlord\Core\Licence\LicenceState;
use Apex\Landlord\Core\Mail\TemplatedMailable;
use Apex\Landlord\Core\Models\EntitlementSnapshot;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\PlatformSetting;
use Apex\Landlord\Core\Models\Tenant;
use Apex\Landlord\Tests\Fixtures\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Laravel\Cashier\Events\WebhookHandled;

// U15-15 (update13 Part A): payment failed → grace → lapsed (automatic suspension) → restored.
beforeEach(function () {
    $this->artisan('migrate')->run();
    $this->artisan('migrate', ['--path' => realpath(__DIR__.'/../../database/migrations/tenant'), '--realpath' => true])->run();
    Mail::fake();
    config()->set('landlord.operators.emails', ['ops@example.com']);
    $this->travelTo('2026-12-01 10:00:00');

    $this->plan = Plan::create(['name' => 'Pro', 'slug' => 'pro', 'base_price_monthly' => 20]);
    $this->tenant = Tenant::create(['id' => 'acme', 'company_name' => 'Acme Ltd', 'billing_email' => 'billing@acme.test', 'stripe_id' => 'cus_acme', 'plan_id' => $this->plan->id]);
    $this->tenant->domains()->create(['domain' => 'acme']);

    $this->webhook = fn (string $type, array $object = []) => event(new WebhookHandled([
        'type' => $type, 'data' => ['object' => ['customer' => 'cus_acme'] + $object],
    ]));
    $this->mailsTo = fn (string $email, string $subjectPart) => Mail::sent(TemplatedMailable::class,
        fn (TemplatedMailable $m) => $m->hasTo($email) && str_contains($m->subjectLine, $subjectPart))->count();
});

test('the state rule: grace from the first failure, 2 days monthly, 5 annual', function () {
    expect(LicenceState::state($this->tenant, 'monthly'))->toBe(LicenceState::ACTIVE);

    $this->tenant->forceFill(['payment_failed_at' => now()])->save();
    $this->travel(47)->hours();
    expect(LicenceState::state($this->tenant, 'monthly'))->toBe(LicenceState::GRACE);
    $this->travel(2)->hours();
    expect(LicenceState::state($this->tenant, 'monthly'))->toBe(LicenceState::LAPSED)
        ->and(LicenceState::state($this->tenant, 'annual'))->toBe(LicenceState::GRACE);   // 5 days
});

test('invoice.payment_failed starts grace once, tells the tenant and the landlord', function () {
    Event::fake([LicencePaymentFailed::class]);

    ($this->webhook)('invoice.payment_failed', ['attempt_count' => 1]);
    $this->travel(1)->day();
    ($this->webhook)('invoice.payment_failed', ['attempt_count' => 2]);   // a retry changes nothing

    expect($this->tenant->fresh()->payment_failed_at->toDateTimeString())->toBe('2026-12-01 10:00:00');
    Event::assertDispatchedTimes(LicencePaymentFailed::class, 1);
    expect(($this->mailsTo)('billing@acme.test', 'Payment failed'))->toBe(1)
        ->and(($this->mailsTo)('ops@example.com', 'Payment failed'))->toBe(1);    // no report email set → operators
    expect(EntitlementSnapshot::current()->licence_state)->toBe('grace');
});

test('the hourly enforcement reminds once, then suspends automatically when grace runs out', function () {
    Event::fake([LicenceLapsed::class]);
    ($this->webhook)('invoice.payment_failed');
    $licence = app(LicenceService::class);

    $this->travel(12)->hours();
    expect($licence->enforce())->toBe(['lapsed' => [], 'reminded' => []]);          // > 24h left
    $this->travel(13)->hours();
    expect($licence->enforce()['reminded'])->toBe(['acme']);
    expect($licence->enforce()['reminded'])->toBe([]);                                // only once
    expect(($this->mailsTo)('billing@acme.test', 'pauses on'))->toBe(1);

    $this->travel(1)->day();
    expect($licence->enforce()['lapsed'])->toBe(['acme']);
    $t = $this->tenant->fresh();
    expect($t->isSuspended())->toBeTrue()
        ->and($t->suspended_category)->toBe('Billing')
        ->and(LicenceState::isAutomaticSuspension($t))->toBeTrue()
        ->and(EntitlementSnapshot::current()->licence_state)->toBe('lapsed')
        ->and(($this->mailsTo)('billing@acme.test', 'has been paused'))->toBe(1);
    Event::assertDispatched(LicenceLapsed::class);
    expect($licence->enforce()['lapsed'])->toBe([]);   // not suspended twice
});

test('invoice.paid restores: clears grace, lifts the AUTOMATIC suspension, records paid-through', function () {
    Event::fake([LicenceRestored::class]);
    ($this->webhook)('invoice.payment_failed');
    $this->travel(3)->days();
    app(LicenceService::class)->enforce();

    $periodEnd = now()->addMonth()->timestamp;
    ($this->webhook)('invoice.paid', ['lines' => ['data' => [['period' => ['end' => $periodEnd]]]]]);

    $t = $this->tenant->fresh();
    expect($t->payment_failed_at)->toBeNull()
        ->and($t->isSuspended())->toBeFalse()
        ->and($t->paid_through->timestamp)->toBe($periodEnd)
        ->and(EntitlementSnapshot::current()->licence_state)->toBe('active')
        ->and(($this->mailsTo)('billing@acme.test', 'running again'))->toBe(1);
    Event::assertDispatched(LicenceRestored::class);
});

test('an operator\'s own suspension is NOT lifted by a payment', function () {
    ($this->webhook)('invoice.payment_failed');
    $this->tenant->fresh()->forceFill(['suspended_at' => now(), 'suspended_category' => 'Abuse', 'suspended_reason' => 'Spam', 'suspended_by' => 'ops@example.com'])->save();

    ($this->webhook)('invoice.paid');

    expect($this->tenant->fresh()->isSuspended())->toBeTrue()
        ->and($this->tenant->fresh()->payment_failed_at)->toBeNull();
});

test('a paying tenant\'s licence runs to paid-through + grace; a free tenant\'s never expires', function () {
    $this->tenant->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_1', 'stripe_status' => 'active']);
    $this->tenant->forceFill(['paid_through' => '2026-12-31 00:00:00'])->save();
    app(SnapshotService::class)->sync($this->tenant->fresh());
    expect(EntitlementSnapshot::current()->licence_valid_until->toDateTimeString())->toBe('2027-01-02 00:00:00')
        ->and(app(Entitlements::class)->licence())->toBe(['state' => 'active', 'validUntil' => '2027-01-02T00:00:00+00:00']);

    $free = Tenant::create(['id' => 'freebie', 'plan_id' => Plan::create(['name' => 'Free', 'slug' => 'free', 'is_free' => true])->id]);
    expect(app(SnapshotService::class)->build($free)['licence_valid_until'])->toBeNull();
});

test('landlord alerts go to the tenant\'s report email, else the central default, else the operators', function () {
    $licence = app(LicenceService::class);
    expect($licence->reportEmails($this->tenant))->toBe(['ops@example.com']);

    config()->set('landlord.licence.report_email', 'billing-alerts@landlord.test');
    expect($licence->reportEmails($this->tenant))->toBe(['billing-alerts@landlord.test']);

    PlatformSetting::set('licence_report_email', 'finance@landlord.test');
    expect($licence->reportEmails($this->tenant))->toBe(['finance@landlord.test']);

    config()->set('auth.providers.users.model', User::class);
    $this->loadLaravelMigrations();
    $this->artisan('migrate')->run();
    $this->artisan('apex-landlord:operator', ['email' => 'ann@example.com', '--password' => 'x'])->run();
    $this->actingAs(User::where('email', 'ann@example.com')->sole())
        ->put('/tenants/acme/report-email', ['report_email' => 'acme-account@landlord.test'])->assertSessionHas('success');
    expect($licence->reportEmails($this->tenant->fresh()))->toBe(['acme-account@landlord.test']);
});
