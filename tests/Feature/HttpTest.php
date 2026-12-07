<?php

use Apex\Autentica\Core\Models\Group;
use Apex\Landlord\Core\Mail\TemplatedMailable;
use Apex\Landlord\Core\Models\EmailTemplate;
use Apex\Landlord\Core\Models\Feature;
use Apex\Landlord\Core\Models\LegalDocument;
use Apex\Landlord\Core\Models\OperatorProfile;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Operators\LandlordResources;
use Apex\Landlord\Core\Operators\OperatorPasswordLink;
use Apex\Landlord\Tests\Fixtures\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

// The package's real routes (routes/central.php) on the central domain, end to end:
// gate, Form Requests (prefixed tables via model classes), controllers, Inertia pages.
beforeEach(function () {
    config()->set('auth.providers.users.model', User::class);
    $this->loadLaravelMigrations();
    $this->artisan('migrate')->run();
    $this->artisan('apex-landlord:operator', ['email' => 'ann@example.com', '--password' => 'secret-pass'])->run();
    $this->ann = User::where('email', 'ann@example.com')->sole();
});

test('the package registers its console, signup, legal and tenant billing routes', function () {
    foreach (['landlord.login', 'landlord.dashboard', 'landlord.tenants.show', 'landlord.plans.access-codes.revoke',
        'landlord.users.block', 'signup', 'signup.code.resolve', 'billing.index', 'billing.resources.checkout.success', 'impersonate'] as $name) {
        expect(Route::has($name))->toBeTrue("missing route {$name}");
    }
    expect(Route::has('landlord.vat-rates.index'))->toBeFalse()   // dropped (D14)
        ->and(Route::has('landlord.roles.index'))->toBeFalse();   // apex-autentica-ui
});

test('a guest is sent to the landlord login; an operator signs in and reaches the dashboard', function () {
    $this->get('/dashboard')->assertRedirect(route('landlord.login'));

    $this->post('/login', ['email' => 'ann@example.com', 'password' => 'secret-pass'])->assertRedirect(route('landlord.dashboard'));
    $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Landlord/Dashboard')->has('dashboard.stats'));
});

test('an operator without the permission is refused by the gate', function () {
    $bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'x']);

    $this->actingAs($bob)->get('/catalog/features')->assertForbidden();
    $this->actingAs($bob)->get('/users')->assertForbidden();
});

test('the catalogue CRUD validates against the prefixed tables', function () {
    $this->actingAs($this->ann);

    $this->post('/catalog/features', ['key' => 'reports', 'label' => 'Reports', 'type' => 'boolean', 'sort_order' => 1])->assertSessionHasNoErrors();
    $this->post('/catalog/features', ['key' => 'reports', 'label' => 'Again', 'type' => 'boolean'])->assertSessionHasErrors('key');   // unique on ll_features
    $feature = Feature::where('key', 'reports')->sole();

    $this->put("/catalog/features/{$feature->id}", ['key' => 'reports', 'label' => 'Reporting', 'type' => 'boolean', 'sort_order' => 1])->assertSessionHasNoErrors();
    $this->post("/catalog/features/{$feature->id}/toggle")->assertRedirect();
    expect($feature->fresh()->label)->toBe('Reporting')->and($feature->fresh()->globally_enabled)->toBeFalse();

    $this->delete("/catalog/features/{$feature->id}")->assertRedirect();
    expect(Feature::count())->toBe(0)->and(Feature::withTrashed()->count())->toBe(1);   // soft-deleted
    $this->post('/catalog/features', ['key' => 'reports', 'label' => 'Reports', 'type' => 'boolean'])->assertSessionHasNoErrors();   // key free again

    $this->get('/catalog/features')->assertInertia(fn (Assert $page) => $page->component('Landlord/Catalog/Features'));
});

test('operators are managed through apex-autentica groups, and the last administrator is protected', function () {
    Mail::fake();
    $this->actingAs($this->ann);

    $this->post('/users', ['first_name' => 'Carl', 'last_name' => 'Vella', 'email' => 'carl@example.com', 'city' => 'Valletta', 'groups' => [LandlordResources::ADMIN_GROUP]])->assertSessionHasNoErrors();
    $carl = User::where('email', 'carl@example.com')->sole();
    expect($carl->belongsToGroup(LandlordResources::ADMIN_GROUP))->toBeTrue()
        ->and($carl->name)->toBe('Carl Vella')   // users.name kept as "First Surname"
        ->and(OperatorProfile::where('user_id', (string) $carl->id)->sole()->city)->toBe('Valletta');
    // The branded password_reset email, linking to the console's reset page (not `password.reset`).
    Mail::assertSent(TemplatedMailable::class, fn ($m) => $m->hasTo('carl@example.com') && str_contains($m->cta['url'] ?? '', '/operator/reset-password/'));
    $this->post("/users/{$carl->id}/send-reset")->assertSessionHas('error');   // again at once: throttled, and said so

    $this->post('/users', ['first_name' => 'Dup', 'email' => 'carl@example.com', 'groups' => ['Nope']])->assertSessionHasErrors(['last_name', 'email', 'groups.0']);

    // A photo travels as a POST carrying _method=put; it is served through the console, and replaced/removed with its file.
    Storage::fake('local');
    $this->post("/users/{$carl->id}", ['_method' => 'put', 'first_name' => 'Carlo', 'last_name' => 'Vella', 'email' => 'carl@example.com',
        'groups' => [LandlordResources::ADMIN_GROUP], 'avatar' => UploadedFile::fake()->image('me.png', 300, 300)])->assertSessionHasNoErrors();
    $path = OperatorProfile::where('user_id', (string) $carl->id)->sole()->avatar_path;
    Storage::disk('local')->assertExists($path);
    expect($carl->fresh()->name)->toBe('Carlo Vella')
        ->and(OperatorProfile::where('user_id', (string) $carl->id)->sole()->city)->toBe('Valletta');   // a field not sent is kept
    $this->get("/users/{$carl->id}/avatar")->assertOk();
    $this->get('/users')->assertInertia(fn (Assert $page) => $page->where('users.data', fn ($rows) => str_contains(collect($rows)->firstWhere('email', 'carl@example.com')['avatar_url'], "/users/{$carl->id}/avatar")
        && collect($rows)->firstWhere('email', 'ann@example.com')['avatar_url'] === null));
    $this->post("/users/{$carl->id}", ['_method' => 'put', 'first_name' => 'Carlo', 'last_name' => 'Vella', 'email' => 'carl@example.com',
        'groups' => [LandlordResources::ADMIN_GROUP], 'avatar_removed' => '1'])->assertSessionHasNoErrors();
    Storage::disk('local')->assertMissing($path);
    $this->get("/users/{$carl->id}/avatar")->assertNotFound();

    $this->post("/users/{$carl->id}/block")->assertSessionHas('success');
    $this->get('/users')->assertInertia(fn (Assert $page) => $page->component('Landlord/Users/Index')
        ->where('users.data', fn ($rows) => collect($rows)->firstWhere('email', 'carl@example.com')['blocked'] === true));

    $this->delete("/users/{$carl->id}")->assertSessionHas('success');
    $this->delete("/users/{$this->ann->id}")->assertSessionHas('error');   // cannot delete yourself
    expect(Group::where('name', LandlordResources::ADMIN_GROUP)->sole()->users()->count())->toBe(1);
});

test('legal documents publish to the public page, and email templates are editable', function () {
    $this->actingAs($this->ann);

    $this->post('/legal/terms', ['title' => 'Terms of Service', 'version' => '1.0', 'body' => '<p>Be nice.</p>'])->assertSessionHasNoErrors();
    expect(LegalDocument::current('terms')?->version)->toBe('1.0');

    $template = EmailTemplate::where('key', 'tenant_resumed')->sole();
    $this->put("/email-templates/{$template->id}", ['subject' => 'Welcome back', 'body' => '<p>Hi</p>'])->assertSessionHasNoErrors();
    expect($template->fresh()->subject)->toBe('Welcome back');

    auth()->logout();
    $this->get('/legal/terms')->assertOk()->assertSee('Terms of Service')->assertSee('<p>Be nice.</p>', false);
});

test('the public signup page lists published plans', function () {
    Plan::create(['name' => 'Free', 'slug' => 'free', 'is_free' => true, 'is_published' => true]);

    $this->get('/signup')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Signup/Index'));
});

test('the Features form validates live through Precognition, server rules included (D19)', function () {
    $this->actingAs($this->ann);
    Feature::create(['key' => 'reports', 'label' => 'Reports']);
    $precog = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'key', 'Accept' => 'application/json'];   // as the precognition client sends

    $this->post('/catalog/features', ['key' => 'reports'], $precog)->assertStatus(422)->assertJsonValidationErrors('key');   // unique
    $this->post('/catalog/features', ['key' => 'Bad Key'], $precog)->assertStatus(422);                                     // regex
    $this->post('/catalog/features', ['key' => 'exports'], $precog)->assertNoContent();                                     // 204
    expect(Feature::count())->toBe(1);   // validation only: nothing created

    $this->get('/catalog/features')->assertInertia(fn (Assert $page) => $page
        ->where('rules.key', 'required|string|max:64|regex:/^[a-z][a-z0-9_]*$/')
        ->where('rules.type', 'required|in:boolean,number'));
});

test('coupons: precognition, euros typed are stored as cents, codes upper-cased, Stripe synced', function () {
    app()->bind(\Apex\Landlord\Core\Billing\StripeSync::class, \Workbench\App\Support\OfflineStripeSync::class);
    $this->actingAs($this->ann);
    \Apex\Landlord\Core\Models\Coupon::create(['name' => 'Launch', 'code' => 'LAUNCH20', 'discount_type' => 'percent', 'percent_off' => 20, 'duration' => 'once']);
    $precog = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'code', 'Accept' => 'application/json'];

    $this->post('/coupons', ['code' => 'launch20'], $precog)->assertStatus(422);   // unique, whatever the case
    $this->post('/coupons', ['code' => 'spring'], $precog)->assertNoContent();

    $this->post('/coupons', ['name' => 'Spring', 'code' => 'spring', 'discount_type' => 'amount', 'amount_off' => '12.50', 'duration' => 'repeating', 'duration_in_months' => 3])
        ->assertSessionHasNoErrors()->assertSessionHas('success');
    $spring = \Apex\Landlord\Core\Models\Coupon::where('code', 'SPRING')->sole();
    expect($spring->amount_off)->toBe(1250)->and($spring->percent_off)->toBeNull();

    $this->get('/coupons')->assertInertia(fn (Assert $page) => $page
        ->component('Landlord/Coupons/Index')
        ->where('rules.amount_off', 'required|numeric|min:0.01')
        ->where('currency.symbol', '€')
        ->has('coupons.data', 2));
});

test('an operator\'s forgotten-password email links to the console\'s reset page', function () {
    Mail::fake();

    $this->post('/operator/forgot-password', ['email' => 'ann@example.com'])->assertSessionHasNoErrors();

    Mail::assertSent(TemplatedMailable::class, fn ($m) => $m->hasTo('ann@example.com') && str_contains($m->cta['url'] ?? '', '/operator/reset-password/') && str_contains($m->subjectLine, 'Reset your'));
});

test('Groups & permissions (apex-autentica-ui) is in the console, behind the landlord gate', function () {
    $this->actingAs($this->ann)->get('/roles')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Landlord/Groups/Index')->has('groups')->has('landlordNav'));

    $bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'x']);
    $bob->grantPermission('landlord_plans', ['read']);
    $this->actingAs($bob)->get('/roles')->assertForbidden();
});

test('the permissions screen offers the landlord custom actions and saving keeps or sets them', function () {
    $this->actingAs($this->ann)->get('/roles')->assertInertia(fn (Assert $page) => $page
        ->where('custom_actions.landlord_tenants', ['suspend' => 'Suspend', 'impersonate' => 'Sign in as', 'bill' => 'Manage billing']));

    $support = Group::create(['name' => 'Support']);
    $support->grantPermission(\Apex\Autentica\Core\Models\SystemResource::where('identifier', 'landlord_tenants')->sole(), ['read', 'suspend', 'impersonate']);
    $customs = fn () => app(\Apex\Autentica\Core\Services\GroupAdministration::class)->customsFor(collect([$support]))[$support->id];

    // Letters only (an older client): the custom actions survive. They were wiped before.
    $this->put("/roles/{$support->id}", ['permissions' => ['landlord_tenants' => 'ru']])->assertSessionHas('success');
    expect($customs())->toBe(['landlord_tenants' => ['suspend', 'impersonate']]);

    // Given: exactly those.
    $this->put("/roles/{$support->id}", ['permissions' => ['landlord_tenants' => 'r'], 'customs' => ['landlord_tenants' => ['bill']]])->assertSessionHas('success');
    expect($customs())->toBe(['landlord_tenants' => ['bill']]);

    // An action the resource does not offer is refused.
    $this->put("/roles/{$support->id}", ['permissions' => ['landlord_plans' => 'r'], 'customs' => ['landlord_plans' => ['suspend']]])->assertSessionHasErrors('customs.landlord_plans');
});

test('editing a plan with tenants on it offers to migrate them (shared as landlordMigration)', function () {
    $plan = Plan::create(['name' => 'Starter', 'slug' => 'starter', 'base_price_monthly' => 19, 'base_price_annual' => 190]);
    \Apex\Landlord\Core\Models\Tenant::create(['id' => 'acme', 'plan_id' => $plan->id]);
    $this->actingAs($this->ann);

    $this->put("/plans/{$plan->id}", ['name' => 'Starter', 'slug' => 'starter', 'base_price_monthly' => 21, 'base_price_annual' => 190])
        ->assertSessionHasNoErrors()->assertSessionHas('migration');

    $this->get('/plans')->assertInertia(fn (Assert $page) => $page
        ->where('landlordMigration.affected', 1)->where('landlordMigration.plan', 'Starter')
        ->where('landlordMigration.changes.0', 'Monthly price: €19.00 → €21.00'));
});

test('the dashboard sends ApexIcon names, plain usage keys and no hard-coded colours', function () {
    config()->set('landlord.dashboard.stats', [['key' => 'active_displays', 'label' => 'Active displays', 'icon' => 'tv']]);
    $this->actingAs($this->ann)->get('/dashboard?period=7d')->assertInertia(fn (Assert $page) => $page
        ->component('Landlord/Dashboard')
        ->where('dashboard.period', '7d')
        ->where('dashboard.stats.0.icon', 'apartment')
        ->where('dashboard.stats.1.key', 'active_displays')
        ->where('dashboard.stats.1.icon', 'tv')
        ->where('dashboard.stats', fn ($stats) => collect($stats)->every(fn ($s) => ! isset($s['color']) && ! str_starts_with($s['icon'], 'pi-')))
        ->where('dashboard.usage_label', null)
        ->has('dashboard.mix.segments')->has('dashboard.features'));
});

test('the signup page carries the plans, the form\'s rules and the legal pages\' paths', function () {
    Plan::create(['name' => 'Free', 'slug' => 'free', 'is_free' => true, 'is_published' => true]);
    LegalDocument::create(['key' => 'privacy', 'title' => 'Privacy', 'version' => '2.0', 'body' => '<p>We keep little.</p>', 'is_current' => true, 'published_at' => now()]);

    $this->get('/signup')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Signup/Index')
        ->where('plans.0.slug', 'free')
        ->where('legal.privacy', '/legal/privacy')
        ->where('documents.privacy.label', 'Privacy Policy')   // read in the page's dialog, not a new tab
        ->where('documents.privacy.html', '<p>We keep little.</p>')
        ->where('documents.dpa', null)                          // not published yet
        ->has('rules.subdomain')->has('rules.password'));
});
