<?php

use Apex\Landlord\Core\Contracts\ProvidesSettings;
use Apex\Landlord\Core\Models\PlatformSetting;
use Apex\Landlord\Core\Settings\PlatformSettings;
use Apex\Landlord\Tests\Fixtures\User;
use Inertia\Testing\AssertableInertia as Assert;

/** A host's own tab (as Pando's tenant baseline will be): its fields, rules and storage. */
class HostBaselineSettings implements ProvidesSettings
{
    public static array $saved = [];

    public function key(): string { return 'security'; }

    public function label(): string { return 'Security'; }

    public function icon(): string { return 'shield'; }

    public function description(): ?string { return 'Ceilings and floors.'; }

    public function fields(): array { return [['key' => 'session_lifetime', 'label' => 'Max session timeout', 'type' => 'number', 'rules' => 'required|integer|min:5']]; }

    public function values(): array { return ['session_lifetime' => 120]; }

    public function rules(): array { return ['session_lifetime' => ['required', 'integer', 'min:5']]; }

    public function save(array $validated): void { static::$saved = $validated; }
}

beforeEach(function () {
    config()->set('auth.providers.users.model', User::class);
    $this->loadLaravelMigrations();
    $this->artisan('migrate')->run();
    $this->artisan('apex-landlord:operator', ['email' => 'ann@example.com', '--password' => 'secret-pass'])->run();
    $this->ann = User::where('email', 'ann@example.com')->sole();
    $this->actingAs($this->ann);
});

test('the Platform tab stores the storage pool and the licence report address', function () {
    $this->get('/settings')->assertInertia(fn (Assert $page) => $page->component('Landlord/Settings/Index')
        ->where('sections.0.key', 'platform')
        ->where('values.storage_pool_mb', 0));

    $this->put('/settings', ['storage_pool_mb' => 50000, 'licence_report_email' => 'billing@example.com'])->assertSessionHasNoErrors();
    expect(PlatformSetting::get('storage_pool_mb'))->toBe('50000')
        ->and(PlatformSetting::get('licence_report_email'))->toBe('billing@example.com');

    $this->put('/settings', ['storage_pool_mb' => -1, 'licence_report_email' => 'not-an-email'])->assertSessionHasErrors(['storage_pool_mb', 'licence_report_email']);
});

test('a host registers its own tab, which saves only its own fields', function () {
    config(['landlord.settings.sections' => [HostBaselineSettings::class, PlatformSettings::class]]);

    $this->get('/settings')->assertInertia(fn (Assert $page) => $page->where('sections.0.key', 'security')
        ->where('sections.1.key', 'platform')
        ->where('values.session_lifetime', 120));

    $this->put('/settings', ['session_lifetime' => 2, 'storage_pool_mb' => 0])->assertSessionHasErrors('session_lifetime');
    $this->put('/settings', ['session_lifetime' => 60, 'storage_pool_mb' => 100])->assertSessionHasNoErrors();
    expect(HostBaselineSettings::$saved)->toBe(['session_lifetime' => 60])
        ->and(PlatformSetting::get('storage_pool_mb'))->toBe('100');
});

test('every tab\'s browser rules are among its server rules', function () {
    foreach ([new PlatformSettings, new HostBaselineSettings] as $section) {
        foreach ($section->fields() as $field) {
            $server = array_filter($section->rules()[$field['key']] ?? [], 'is_string');
            foreach (explode('|', $field['rules'] ?? '') as $rule) {
                if ($rule !== '') {
                    expect($server)->toContain($rule);
                }
            }
        }
    }
});
