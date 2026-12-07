<?php

namespace Workbench\Database\Seeders;

use Apex\Landlord\Core\Models\Coupon;
use Apex\Landlord\Core\Models\Feature;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Resource;
use Apex\Landlord\Core\Tenancy\TenantProvisioner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

/**
 * Demo data for the workbench: a catalogue, three plans, coupons, an operator and three
 * tenants provisioned the real way (each gets its own SQLite database).
 *
 *   Operator:  ann@example.com / password   (Landlord Administrators)
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (glob(database_path('wb_tenant_*.sqlite')) as $file) {
            @unlink($file); // a fresh build starts with no tenant databases
        }

        Artisan::call('apex-landlord:operator', ['email' => 'ann@example.com', '--name' => 'Ann Borg', '--password' => 'password']);

        $f = fn (string $key, string $label, string $section, array $extra = []) => Feature::create(['key' => $key, 'label' => $label, 'section' => $section] + $extra);
        $features = [
            'reports' => $f('reports', 'Reports', 'Insight'),
            'api' => $f('api', 'API access', 'Integrations'),
            'branding' => $f('branding', 'Custom branding', 'Look & feel'),
            'sso' => $f('sso', 'Single sign-on', 'Security', ['globally_enabled' => false]),
            'retention' => $f('retention', 'Data retention', 'Insight', ['type' => 'number', 'unit' => 'days']),
        ];
        $users = Resource::create(['key' => 'users', 'label' => 'Users', 'unit' => 'users', 'section' => 'People']);
        $storage = Resource::create(['key' => 'storage', 'label' => 'Storage', 'unit' => 'GB', 'section' => 'Data']);

        $plan = function (string $name, float $monthly, bool $free, array $feats, array $usersTiers, array $storageTiers, int $order) use ($features, $users, $storage) {
            $p = Plan::create(['name' => $name, 'slug' => strtolower($name), 'is_free' => $free, 'is_published' => true,
                'base_price_monthly' => $monthly, 'base_price_annual' => $monthly * 10, 'sort_order' => $order]);
            foreach ($feats as $key => $value) {
                $p->features()->attach($features[$key], ['value' => (string) $value]);
            }
            $p->resources()->attach($users, ['tiers' => json_encode($usersTiers)]);
            $p->resources()->attach($storage, ['tiers' => json_encode($storageTiers)]);

            return $p;
        };
        $freePlan = $plan('Free', 0, true, ['retention' => 30], [['up_to' => 3, 'unit_price' => 0]], [['up_to' => 1, 'unit_price' => 0]], 1);
        $starter = $plan('Starter', 19, false, ['reports' => 1, 'retention' => 90], [['up_to' => 5, 'unit_price' => 0], ['up_to' => 25, 'unit_price' => 4]], [['up_to' => 10, 'unit_price' => 0], ['up_to' => null, 'unit_price' => 0.5]], 2);
        $pro = $plan('Pro', 49, false, ['reports' => 1, 'api' => 1, 'branding' => 1, 'retention' => 365], [['up_to' => 20, 'unit_price' => 0], ['up_to' => null, 'unit_price' => 3]], [['up_to' => 50, 'unit_price' => 0], ['up_to' => null, 'unit_price' => 0.4]], 3);
        $pro->update(['is_popular' => true]);

        Coupon::create(['name' => 'Launch 20%', 'code' => 'LAUNCH20', 'discount_type' => 'percent', 'percent_off' => 20, 'duration' => 'repeating', 'duration_in_months' => 3]);
        Coupon::create(['name' => 'Charity', 'code' => 'CHARITY', 'discount_type' => 'percent', 'percent_off' => 100, 'duration' => 'forever', 'plan_ids' => [$starter->id]]);
        Coupon::create(['name' => 'Ten off', 'code' => 'TENOFF', 'discount_type' => 'amount', 'amount_off' => 1000, 'currency' => 'eur', 'duration' => 'once', 'is_active' => false]);

        app(\Apex\Landlord\Core\Billing\StripeSync::class)->syncPlans();   // offline: placeholder price ids

        $provisioner = app(TenantProvisioner::class);
        foreach ([['acme', 'Acme Ltd', $pro], ['globex', 'Globex Corporation', $starter], ['initech', 'Initech', $freePlan]] as [$id, $company, $p]) {
            $provisioner->provision([
                'subdomain' => $id, 'company_name' => $company, 'plan_id' => $p->id,
                'owner_name' => 'Owner of '.$company, 'owner_email' => "owner@{$id}.test",
                'owner_password_hash' => Hash::make('password'), 'email_verified' => true,
            ]);
            tenancy()->end();
        }

        // 90 days of made-up history, so the dashboard's trends have something to draw (a real
        // app records one row a day: landlord:metrics-snapshot). Today's point is computed live.
        for ($day = 90; $day >= 1; $day--) {
            $tenants = 1 + intdiv(90 - $day, 30);                  // 1 → 3 over the period
            $paid = max(0, $tenants - 1);
            \Apex\Landlord\Core\Models\PlatformMetric::create([
                'date' => now()->subDays($day)->toDateString(),
                'tenants' => $tenants,
                'paid_subs' => $paid,
                'free_subs' => $tenants - $paid,
                'mrr_cents' => $paid ? (1900 + ($paid > 1 ? 4900 : 0)) + (90 - $day) * 10 : 0,
            ]);
        }
    }
}
