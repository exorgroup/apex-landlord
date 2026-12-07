<?php

namespace Apex\Landlord\Core\Entitlements;

use Apex\Landlord\Core\Billing\GraduatedPricing;
use Apex\Landlord\Core\Contracts\ExtendsSnapshot;
use Apex\Landlord\Core\Licence\LicenceState;
use Apex\Landlord\Core\Models\EntitlementSnapshot;
use Apex\Landlord\Core\Models\PendingDowngrade;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Resource;
use Apex\Landlord\Core\Models\Tenant;
use Laravel\Cashier\Subscription;

// Phase D1 (MULTITENANCY.md §5.2): mirrors a tenant's plan entitlements from CENTRAL
// (the source of truth — plan catalogue + Cashier subscription) into the TENANT DB's
// single-row entitlement_snapshot. Called on provisioning, on every plan/quantity
// change, and (Phase D2) on a global kill-switch flip. The snapshot is a cache, not
// the security boundary — quota-consuming writes still re-check central (§5.2).
//
// build() reads central data and MUST run in central context; sync() then writes the
// result inside $tenant->run() (tenant context). Never call build() inside run().
class SnapshotService
{
    // Compute the snapshot payload for a tenant from its plan + current subscription.
    public function build(Tenant $tenant): array
    {
        $sub = $tenant->subscription('default');
        $plan = $this->resolvePlan($tenant, $sub);

        $features = [];
        $limits = [];
        $cycle = null;

        if ($plan) {
            foreach ($plan->features as $f) {
                // Global kill switch (§5.0): a feature disabled centrally is excluded
                // from every snapshot regardless of plan.
                if (! $f->globally_enabled) {
                    continue;
                }
                // boolean feature present → true; number feature → its numeric value.
                $features[$f->key] = $f->type === 'number' ? 0 + $f->pivot->value : true;
            }

            $cycle = $this->resolveCycle($plan, $sub);
            $purchased = $this->resolveAddonQuantities($plan, $sub);
            foreach ($plan->resources as $r) {
                // update01.md §4.4: limit = purchased/reserved quantity, floor = the plan's
                // free-included band. `null` = unlimited (single blank-up_to @€0 tier).
                $tiers = json_decode($r->pivot->tiers ?? '[]', true) ?: [];
                $included = GraduatedPricing::included($tiers);
                $limits[$r->key] = $included === null
                    ? null
                    : max($included, (int) ($purchased[$r->key] ?? 0));
            }
            // Catalogue resources the plan does NOT offer (no tiers attached) → 0 =
            // not available (denied), distinct from null = unlimited.
            foreach (Resource::pluck('key') as $key) {
                if (! array_key_exists($key, $limits)) {
                    $limits[$key] = 0;
                }
            }

            // update06 — a self-serve scheduled reduction tightens the CAP immediately
            // (so usage can't be re-inflated above the target during the remaining term),
            // while the Stripe quantity/price only drops when applied at renewal.
            foreach (PendingDowngrade::where('tenant_id', $tenant->getKey())->whereNull('applied_at')->get() as $pd) {
                if (! array_key_exists($pd->resource_key, $limits)) {
                    continue;
                }
                $cur = $limits[$pd->resource_key];
                $limits[$pd->resource_key] = $cur === null ? $pd->target_qty : min((int) $cur, (int) $pd->target_qty);
            }
        }

        return [
            'plan_id' => $plan?->id,
            'plan_name' => $plan?->name,
            'plan_slug' => $plan?->slug,
            'cycle' => $cycle,
            'status' => $sub?->stripe_status ?? 'none',
            'features' => $features,
            'limits' => $limits,
            // The storage resource's display unit (MB/GB/TB), so the tenant app honours the
            // plan's configured unit for enforcement + display. Default MB.
            'storage_unit' => Resource::where('key', config('landlord.storage.resource', 'storage'))->value('unit') ?: 'MB',
            // The host's own per-tenant data (ExtendsSnapshot), read centrally.
            'extras' => $this->buildExtras($tenant),
            // Licence (U15-15): read tenant-side without asking central; players enforce the date offline.
            'licence_state' => LicenceState::state($tenant, $cycle),
            'licence_valid_until' => LicenceState::validUntil($tenant, $cycle, (bool) $sub?->valid() && ! ($plan?->is_free)),
        ];
    }

    /** @return list<ExtendsSnapshot> */
    private function extensions(): array
    {
        return array_map(fn (string $class) => app($class), (array) config('landlord.snapshot.extensions', []));
    }

    private function buildExtras(Tenant $tenant): array
    {
        $extras = [];
        foreach ($this->extensions() as $extension) {
            $extras = array_merge($extras, $extension->build($tenant));
        }

        return $extras;
    }

    /** Tenant context: let each extension act on the freshly written extras. */
    private function applyExtras(array $extras): void
    {
        foreach ($this->extensions() as $extension) {
            $extension->apply($extras);
        }
    }

    // Build (central) then write the snapshot row into the tenant DB (tenant context).
    // Respects an active pending plan change (§4.2): the frozen `current` is left alone
    // until the boundary, so e.g. the migration swap's subscription webhook can't
    // overwrite it. $force overrides this (and clears pending) for deliberate operator
    // plan changes that supersede a staged migration.
    public function sync(Tenant $tenant, bool $force = false): void
    {
        $payload = $this->build($tenant);

        $tenant->run(function () use ($payload, $force) {
            $existing = EntitlementSnapshot::current();
            if (! $force && $existing && $existing->hasPending() && ! $existing->pendingIsDue()) {
                // Pending plan window: keep the frozen plan/pending fields untouched, but
                // the host's extras are independent of billing — still propagate them.
                $existing->update(['extras' => $payload['extras']]);
                $this->applyExtras($payload['extras']);

                return;
            }

            $data = $payload + ['synced_at' => now()];
            if ($force) {
                $data += ['pending_plan_name' => null, 'pending_cycle' => null, 'pending_features' => null, 'pending_limits' => null, 'pending_effective_at' => null];
            }

            EntitlementSnapshot::updateOrCreate(['id' => EntitlementSnapshot::ROW_ID], $data);

            $this->applyExtras($payload['extras']);
        });

        \Apex\Landlord\Core\Events\SnapshotSynced::dispatch($tenant);
    }

    // Stage a plan change as PENDING on a tenant's snapshot (does not touch current).
    // $newLimits already accounts for the tenant's purchased add-ons on the new base.
    public function stagePending(Tenant $tenant, string $planName, ?string $cycle, array $features, array $limits, \DateTimeInterface $effectiveAt): void
    {
        $tenant->run(function () use ($planName, $cycle, $features, $limits, $effectiveAt) {
            $snap = EntitlementSnapshot::current() ?? new EntitlementSnapshot(['id' => EntitlementSnapshot::ROW_ID]);
            $snap->fill([
                'id' => EntitlementSnapshot::ROW_ID,
                'pending_plan_name' => $planName,
                'pending_cycle' => $cycle,
                'pending_features' => $features,
                'pending_limits' => $limits,
                'pending_effective_at' => $effectiveAt,
            ])->save();
        });
    }

    // Re-mirror every tenant — used when a landlord-level change (e.g. the global
    // kill switch, Phase D2) affects all snapshots at once. Best-effort per tenant.
    public function syncAll(): void
    {
        Tenant::model()::cursor()->each(function (Tenant $tenant) {
            try {
                $this->sync($tenant);
            } catch (\Throwable $e) {
                report($e); // skip a tenant whose DB is unreachable; don't abort the run
            }
        });
    }

    // Which plan the tenant is actually on. The subscription is the billing truth, so
    // when one exists we resolve the plan from its base price; otherwise we fall back
    // to the plan recorded on the tenant at provisioning (plan_id).
    public function resolvePlan(Tenant $tenant, ?Subscription $sub): ?Plan
    {
        if ($sub) {
            $priceIds = $sub->items->pluck('stripe_price')->all();
            $plan = Plan::with(['features', 'resources'])
                ->where(fn ($q) => $q
                    ->whereIn('stripe_price_monthly_id', $priceIds)
                    ->orWhereIn('stripe_price_annual_id', $priceIds))
                ->first();
            if ($plan) {
                return $plan;
            }
        }

        return $tenant->plan_id
            ? Plan::with(['features', 'resources'])->find($tenant->plan_id)
            : null;
    }

    // monthly | annual | null — from which base price the subscription carries.
    public function resolveCycle(Plan $plan, ?Subscription $sub): ?string
    {
        if (! $sub) {
            return null;
        }

        $priceIds = $sub->items->pluck('stripe_price')->all();
        if ($plan->stripe_price_annual_id && in_array($plan->stripe_price_annual_id, $priceIds, true)) {
            return 'annual';
        }
        if ($plan->stripe_price_monthly_id && in_array($plan->stripe_price_monthly_id, $priceIds, true)) {
            return 'monthly';
        }

        return null;
    }

    // resourceKey => purchased quantity (total), from the subscription's per-resource items.
    public function resolveAddonQuantities(Plan $plan, ?Subscription $sub): array
    {
        if (! $sub) {
            return [];
        }

        $priceToKey = [];
        foreach ($plan->resources as $r) {
            foreach (['stripe_price_monthly_id', 'stripe_price_annual_id'] as $col) {
                if ($r->pivot->{$col}) {
                    $priceToKey[$r->pivot->{$col}] = $r->key;
                }
            }
        }

        $qty = [];
        foreach ($sub->items as $item) {
            $key = $priceToKey[$item->stripe_price] ?? null;
            if ($key !== null) {
                $qty[$key] = ($qty[$key] ?? 0) + (int) $item->quantity;
            }
        }

        return $qty;
    }
}
