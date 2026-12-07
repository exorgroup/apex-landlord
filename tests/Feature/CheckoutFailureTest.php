<?php

use Apex\Landlord\Core\Billing\CheckoutService;
use Apex\Landlord\Core\Events\CheckoutFailed;
use Apex\Landlord\Core\Mail\TemplatedMailable;
use Apex\Landlord\Core\Models\PendingSignup;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Tenant;
use Apex\Landlord\Tests\Fixtures\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Stancl\Tenancy\Database\Models\ImpersonationToken;

// U15-14: a customer who chose to pay and did not end up on their plan is never silent.
beforeEach(function () {
    config()->set('auth.providers.users.model', User::class);
    $this->loadLaravelMigrations();
    $this->artisan('migrate')->run();

    $this->free = Plan::create(['name' => 'Free', 'slug' => 'free', 'is_free' => true, 'is_published' => true]);
    $this->pro = Plan::create(['name' => 'Pro', 'slug' => 'pro', 'is_published' => true, 'base_price_monthly' => 20, 'base_price_annual' => 200]);

    $this->signup = fn (Plan $plan) => PendingSignup::create([
        'token' => str_repeat('t', 64), 'company_name' => 'Acme Ltd', 'subdomain' => 'acme',
        'owner_name' => 'Ann Borg', 'owner_email' => 'ann@acme.test', 'password_hash' => Hash::make('x'),
        'plan_id' => $plan->id, 'cycle' => 'monthly', 'addons' => [], 'expires_at' => now()->addDay(),
    ]);
});

/** The landing page the customer's one-time sign-in token sends them to. */
function landing(): ?string
{
    return ImpersonationToken::query()->latest('created_at')->value('redirect_url');
}

test('B: a paid plan with no Stripe price never lands silently on Free', function () {
    Event::fake([CheckoutFailed::class]);
    ($this->signup)($this->pro);   // priced, but billing:sync-stripe never ran: no Stripe price ids

    $this->get('/signup/verify/'.str_repeat('t', 64))->assertRedirect();

    Event::assertDispatched(CheckoutFailed::class, fn (CheckoutFailed $e) => $e->reason === CheckoutFailed::NO_PRICE
        && $e->plan === 'Pro' && $e->tenant->getKey() === 'acme' && ! $e->paid());
    expect(landing())->toBe('/billing?checkout=failed')
        ->and(Tenant::find('acme')->plan_id)->toBe($this->free->id);   // still never paid entitlements
});

test('A: a paid plan that costs nothing in the cycle is reported, not quietly put on Free', function () {
    Event::fake([CheckoutFailed::class]);
    $this->pro->update(['base_price_monthly' => 0]);
    ($this->signup)($this->pro);

    $this->get('/signup/verify/'.str_repeat('t', 64));

    Event::assertDispatched(CheckoutFailed::class, fn (CheckoutFailed $e) => $e->reason === CheckoutFailed::NO_CHARGE);
    expect(landing())->toBe('/billing?checkout=failed');
});

test('C: Stripe refusing the session is reported with its error', function () {
    Event::fake([CheckoutFailed::class]);
    $this->pro->forceFill(['stripe_price_monthly_id' => 'price_base_m'])->save();
    app()->instance(CheckoutService::class, new class extends CheckoutService
    {
        public function createSession($tenant, array $lineItems, string $successUrl, string $cancelUrl, array $opts = [])
        {
            throw new RuntimeException('No such price: price_base_m');
        }
    });
    ($this->signup)($this->pro);

    $this->get('/signup/verify/'.str_repeat('t', 64));

    Event::assertDispatched(CheckoutFailed::class, fn (CheckoutFailed $e) => $e->reason === CheckoutFailed::SESSION_ERROR
        && str_contains($e->detail, 'No such price'));
    expect(landing())->toBe('/billing?checkout=failed');
});

test('a free signup is not a failure', function () {
    Event::fake([CheckoutFailed::class]);
    ($this->signup)($this->free);

    $this->get('/signup/verify/'.str_repeat('t', 64));

    Event::assertNotDispatched(CheckoutFailed::class);
    expect(landing())->toBe('/dashboard');
});

test('the operators are emailed what happened and what to do', function () {
    Mail::fake();
    config()->set('landlord.operators.emails', ['ops@example.com']);
    $tenant = Tenant::create(['id' => 'acme']);

    CheckoutFailed::dispatch($tenant, CheckoutFailed::NO_PRICE, 'No Stripe monthly price.', 'Pro', 'monthly');
    app()->terminate();   // operator mail is sent after the response

    Mail::assertSent(TemplatedMailable::class, fn (TemplatedMailable $m) => $m->hasTo('ops@example.com')
        && $m->subjectLine === 'Checkout failed: acme (Pro)'
        && str_contains($m->bodyHtml, 'billing:sync-stripe'));
});
