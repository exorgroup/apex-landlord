<?php

namespace Apex\Landlord\Core\Billing;

use Apex\Landlord\Core\Entitlements\SnapshotService;
use Apex\Landlord\Core\Mail\TemplatedMail;

use Apex\Landlord\Core\Models\EntitlementSnapshot;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Support\Carbon;

// Migrates existing subscribers when a plan's pricing/entitlements change
// (MULTITENANCY.md §4.2). For each tenant on the plan it stages the new entitlements as
// PENDING (effective at the next renewal, or after a notice period for free tenants),
// does a no-proration Stripe swap to the new prices preserving purchased add-on
// quantities, and emails the owner the change list. Grandfathering-safe: current
// entitlements/price stay until the boundary, where the snapshot auto-switches.
class PlanMigrationService
{
    public function __construct(private SnapshotService $snapshots, private TemplatedMail $mail) {}

    // $before = PlanChange::capture() (old bases) ; $changes = human-readable lines.
    public function migrate(Plan $plan, array $before, array $changes): array
    {
        $plan->loadMissing('features', 'resources');
        $noticeDays = (int) config('landlord.plans.change_notice_days', 30);
        $changesHtml = '<ul>'.collect($changes)->map(fn ($c) => '<li>'.e($c).'</li>')->implode('').'</ul>';

        $newFeatures = [];
        foreach ($plan->features as $f) {
            if (! $f->globally_enabled) {
                continue;
            }
            $newFeatures[$f->key] = $f->type === 'number' ? 0 + $f->pivot->value : true;
        }

        $migrated = 0;
        $emailed = 0;
        $failed = 0;

        // plan_id is a stancl `data` attribute, not a real column → query the JSON path.
        foreach (Tenant::model()::where('data->plan_id', $plan->id)->cursor() as $tenant) {
            try {
                $sub = $tenant->subscription('default');
                $valid = $sub && $sub->valid();

                [$cycle, $effective] = $this->cycleAndEffective($sub, $valid, $noticeDays);
                // DEV switch: apply immediately — effective now ⇒ pending is due ⇒ the next snapshot
                // read promotes it to current (no renewal/notice wait). Production grandfathers.
                if (config('landlord.plans.change_immediate')) {
                    $effective = now();
                }
                $current = $tenant->run(fn () => optional(EntitlementSnapshot::current())->limits ?? []);

                // Preserve purchased add-ons: addon = current total − old base; apply to new base.
                $newLimits = [];
                $swap = [];
                $col = $cycle === 'annual' ? 'stripe_price_annual_id' : 'stripe_price_monthly_id';
                if ($plan->{$col}) {
                    $swap[$plan->{$col}] = ['quantity' => 1];
                }
                // Graduated model (as SnapshotService::build / CheckoutService): a resource's
                // limit is max(the NEW plan's free-included band, what the tenant holds now);
                // null = unlimited free. The Stripe quantity is that whole allocation (the free
                // band bills at 0). Pando's original read a `base` column that the graduated-
                // pricing overhaul removed, so new free bands never reached migrated tenants
                // and unlimited resources became 0 ("not offered").
                foreach ($plan->resources as $r) {
                    $tiers = json_decode($r->pivot->tiers ?? '[]', true) ?: [];
                    if (empty($tiers)) {
                        continue; // not offered on the new plan → SnapshotService gives 0 at the switch
                    }
                    $included = GraduatedPricing::included($tiers);
                    $held = array_key_exists($r->key, $current) ? $current[$r->key] : 0;
                    $newLimits[$r->key] = ($included === null || $held === null)
                        ? null
                        : max($included, (int) $held);
                    if ($newLimits[$r->key] !== null && $newLimits[$r->key] > 0 && $r->pivot->{$col}) {
                        $swap[$r->pivot->{$col}] = ['quantity' => $newLimits[$r->key]];
                    }
                }

                $this->snapshots->stagePending($tenant, $plan->name, $cycle, $newFeatures, $newLimits, $effective);

                if ($valid && count($swap)) {
                    $sub->noProrate()->swap($swap); // new price from next renewal, no proration
                    $migrated++;
                }

                if ($tenant->billing_email && $this->mail->send('plan_changed', (string) $tenant->billing_email, [
                    'owner_name' => $this->ownerName($tenant),
                    'plan' => $plan->name,
                    'effective' => $effective->toFormattedDateString(),
                ], null, ['changes' => $changesHtml], null, [
                    ['New plan', $plan->name],
                    ['Effective', $effective->toFormattedDateString()],
                ])) {
                    $emailed++;
                }
            } catch (\Throwable $e) {
                report($e);
                $failed++;
            }
        }

        return ['migrated' => $migrated, 'emailed' => $emailed, 'failed' => $failed];
    }

    // [cycle, effectiveDate] — read the cycle from the live Stripe subscription's interval
    // (robust to repointed price ids); effective = next renewal, or now + notice for free.
    private function cycleAndEffective($sub, bool $valid, int $noticeDays): array
    {
        if (! $valid) {
            return ['monthly', now()->addDays($noticeDays)];
        }

        try {
            $stripeSub = $sub->asStripeSubscription(['expand' => ['items.data.price']]);
            $interval = $stripeSub->items->data[0]->price->recurring->interval ?? 'month';

            return [$interval === 'year' ? 'annual' : 'monthly', Carbon::createFromTimestamp($stripeSub->current_period_end)];
        } catch (\Throwable $e) {
            return ['monthly', now()->addDays($noticeDays)];
        }
    }

    private function ownerName(Tenant $tenant): string
    {
        try {
            return $tenant->run(fn () => config('auth.providers.users.model')::orderBy('id')->value('name')) ?: ($tenant->company_name ?? $tenant->getKey());
        } catch (\Throwable $e) {
            return $tenant->company_name ?? $tenant->getKey();
        }
    }
}
