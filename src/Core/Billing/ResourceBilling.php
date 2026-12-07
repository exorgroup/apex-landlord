<?php

namespace Apex\Landlord\Core\Billing;

use Apex\Landlord\Core\Entitlements\Entitlements;
use Apex\Landlord\Core\Entitlements\SnapshotService;
use Apex\Landlord\Core\Entitlements\StoragePool;

use Apex\Landlord\Core\Models\EntitlementSnapshot;
use Apex\Landlord\Core\Models\PendingDowngrade;
use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

// update06 — self-serve mid-cycle resource add-ons on the tenant Billing page.
// Additions charge IMMEDIATELY (prorated, on the single existing subscription); reductions
// SCHEDULE to the next renewal (pending_downgrades) with the entitlement cap tightening now.
// Reuses SnapshotService (plan/cycle/qty resolvers), GraduatedPricing and StoragePool.
//
// Called from the tenant app (tenant context); central reads run inside tenancy()->central().
class ResourceBilling
{
    public function __construct(
        private SnapshotService $snapshots,
        private StoragePool $storagePool,
        private CheckoutService $checkout,
    ) {}

    // Cache key guarding the billing-Checkout return URLs (one-time token).
    public static function checkoutCacheKey(Tenant $tenant): string
    {
        return 'billing_checkout_'.$tenant->getKey();
    }

    // ── Read: per-resource state for the "Manage resources" panel ─────────────────────
    public function state(Tenant $tenant): array
    {
        $used = $this->usage();

        return tenancy()->central(function () use ($tenant, $used) {
            $sub = $tenant->subscription('default');
            $plan = $this->snapshots->resolvePlan($tenant, $sub);
            if (! $plan) {
                return ['cycle' => null, 'has_subscription' => false, 'resources' => []];
            }

            $cycle = $this->snapshots->resolveCycle($plan, $sub) ?? 'monthly';
            $qty = $this->snapshots->resolveAddonQuantities($plan, $sub);
            $pending = PendingDowngrade::where('tenant_id', $tenant->getKey())
                ->whereNull('applied_at')->pluck('target_qty', 'resource_key');
            $mult = $cycle === 'annual' ? 12 : 1;

            $rows = [];
            foreach ($plan->resources as $r) {
                $tiers = json_decode($r->pivot->tiers ?? '[]', true) ?: [];
                if (empty($tiers)) {
                    continue; // resource not offered on this plan
                }
                $included = GraduatedPricing::included($tiers);   // int|null (null = unlimited free)
                $cap = GraduatedPricing::cap($tiers);             // int|null (null = unlimited)
                $u = (int) ($used[$r->key] ?? 0);
                $allocated = $included === null ? null : max($included, (int) ($qty[$r->key] ?? 0));
                $from = $allocated ?? ($included ?? 0);

                $rows[] = [
                    'key' => $r->key,
                    'label' => $r->label,
                    'unit' => $r->unit,
                    'addonable' => (bool) $r->pivot->stripe_price_monthly_id,
                    'included' => $included,
                    'used' => $u,
                    'allocated' => $allocated,
                    'min' => max($included ?? 0, $u),
                    'max' => $cap,                                // null = unlimited
                    'pending' => isset($pending[$r->key]) ? (int) $pending[$r->key] : null,
                    // per-unit price of the NEXT unit (for the "+€X/unit" hint), cycle-adjusted.
                    'next_unit_price' => round(($this->stepCents($tiers, $from) * $mult) / 100, 2),
                ];
            }

            return ['cycle' => $cycle, 'has_subscription' => (bool) $sub, 'resources' => $rows];
        });
    }

    // ── Preview: estimated immediate charge (increases) + scheduled reductions ────────
    public function preview(Tenant $tenant, array $targets): array
    {
        return tenancy()->central(function () use ($tenant, $targets) {
            $sub = $tenant->subscription('default');
            $plan = $this->snapshots->resolvePlan($tenant, $sub);
            if (! $plan) {
                return ['charge' => 0, 'scheduled' => [], 'renewal_date' => null];
            }
            $cycle = $this->snapshots->resolveCycle($plan, $sub) ?? 'monthly';
            $mult = $cycle === 'annual' ? 12 : 1;
            $current = $this->snapshots->resolveAddonQuantities($plan, $sub);

            [$fraction, $renewal] = $this->periodFraction($sub);

            $chargeCents = 0;
            $scheduled = [];
            foreach ($plan->resources as $r) {
                $tiers = json_decode($r->pivot->tiers ?? '[]', true) ?: [];
                if (empty($tiers) || ! array_key_exists($r->key, $targets)) {
                    continue;
                }
                $included = GraduatedPricing::included($tiers);
                $curQty = max($included ?? 0, (int) ($current[$r->key] ?? 0));
                $target = (int) $targets[$r->key];
                if ($target > $curQty) {
                    $delta = (GraduatedPricing::price($tiers, $target) - GraduatedPricing::price($tiers, $curQty)) * $mult;
                    $chargeCents += (int) round($delta * $fraction);
                } elseif ($target < $curQty) {
                    $scheduled[] = ['key' => $r->key, 'label' => $r->label, 'target' => $target];
                }
            }

            return [
                'charge' => round($chargeCents / 100, 2),   // ex-VAT estimate (Stripe Tax adds VAT at checkout)
                'scheduled' => $scheduled,
                'renewal_date' => $renewal,
                'cycle' => $cycle,
            ];
        });
    }

    // ── Apply: increases now (prorated invoice), decreases scheduled to renewal ───────
    // $returnUrls(string $token): [successUrl, cancelUrl] for the hosted Checkout used when the
    // tenant has no subscription yet. Built by the Http layer (Core knows no routes); the success
    // URL must carry `session_id={CHECKOUT_SESSION_ID}` and both must carry the token.
    public function apply(Tenant $tenant, array $targets, ?\Closure $returnUrls = null): array
    {
        $used = $this->usage();

        return tenancy()->central(function () use ($tenant, $used, $targets, $returnUrls) {
            $sub = $tenant->subscription('default');
            $plan = $this->snapshots->resolvePlan($tenant, $sub);
            if (! $plan) {
                throw new RuntimeException('No plan to change.');
            }
            $cycle = $this->snapshots->resolveCycle($plan, $sub) ?? 'monthly';
            $col = $cycle === 'annual' ? 'stripe_price_annual_id' : 'stripe_price_monthly_id';
            $current = $this->snapshots->resolveAddonQuantities($plan, $sub);

            $finalQty = [];   // key => quantity to bill NOW (increases applied; decreases stay)
            $increases = [];  // key => target
            $decreases = [];  // key => target
            $meta = [];       // key => [tiers, included, cap, addonable, label]

            foreach ($plan->resources as $r) {
                $tiers = json_decode($r->pivot->tiers ?? '[]', true) ?: [];
                if (empty($tiers)) {
                    continue;
                }
                $included = GraduatedPricing::included($tiers);
                $meta[$r->key] = [
                    'included' => $included, 'cap' => GraduatedPricing::cap($tiers),
                    'addonable' => (bool) $r->pivot->{$col}, 'label' => $r->label,
                ];
                $finalQty[$r->key] = max($included ?? 0, (int) ($current[$r->key] ?? 0)); // keep by default
            }

            foreach ($targets as $key => $target) {
                $target = (int) $target;
                if (! isset($meta[$key])) {
                    continue; // unknown / not offered — ignore
                }
                $m = $meta[$key];
                $curQty = $finalQty[$key];
                if ($target === $curQty) {
                    continue;
                }
                if (! $m['addonable']) {
                    throw new RuntimeException("“{$m['label']}” can’t be changed here — please contact us.");
                }
                $floor = max($m['included'] ?? 0, (int) ($used[$key] ?? 0));
                if ($target < $floor) {
                    throw new RuntimeException("Delete some {$m['label']} in use before reducing below {$floor}.");
                }
                if ($m['cap'] !== null && $target > $m['cap']) {
                    throw new RuntimeException("Maximum {$m['cap']} {$m['label']} on this plan.");
                }
                if ($target > $curQty) {
                    $increases[$key] = $target;
                    $finalQty[$key] = $target;
                } else {
                    $decreases[$key] = $target; // finalQty stays at current for billing
                }
            }

            if (empty($increases) && empty($decreases)) {
                throw new RuntimeException('No changes to apply.');
            }

            // Storage-pool guard (only when storage is increasing).
            if (isset($increases[(string) config('landlord.storage.resource', 'storage')])) {
                if ($deny = $this->storagePool->denyForSale($this->storagePool->requestedReserved($plan, $finalQty), $tenant->getKey())) {
                    throw new RuntimeException($deny);
                }
            }

            $charged = 0.0;

            // Increases → immediate prorated invoice on the existing subscription.
            if (! empty($increases)) {
                if (! $sub) {
                    // update08 — no subscription yet (Free / operator-provisioned tenant): we
                    // can't swapAndInvoice, so establish one via hosted Stripe Checkout carrying
                    // the base plan + the FULL desired quantities (graduated prices keep the
                    // free-included band at €0). The caller redirects to $checkout['checkout'];
                    // the subscription + snapshot are finalized on the Checkout return.
                    $lineItems = $this->checkout->lineItems($plan, $cycle, $finalQty);
                    if (empty($lineItems)) {
                        throw new RuntimeException('These resources aren’t available for self-service purchase — please contact us.');
                    }
                    $coToken = Str::random(40);
                    Cache::put(self::checkoutCacheKey($tenant), $coToken, now()->addHour());
                    if (! $returnUrls) {
                        throw new RuntimeException('No Checkout return URLs were given for a tenant without a subscription.');
                    }
                    [$success, $cancel] = $returnUrls($coToken);
                    $session = $this->checkout->createSession($tenant, $lineItems, $success, $cancel);

                    return ['charged' => 0.0, 'scheduled' => [], 'checkout' => $session->url];
                }
                $prices = [$plan->{$col} => ['quantity' => 1]]; // base
                foreach ($plan->resources as $r) {
                    $pid = $r->pivot->{$col};
                    if ($pid && ($finalQty[$r->key] ?? 0) > 0) {
                        $prices[$pid] = ['quantity' => $finalQty[$r->key]];
                    }
                }
                $sub->swapAndInvoice($prices);
                try {
                    $inv = $tenant->invoicesIncludingPending()->first();
                    $charged = $inv ? $inv->asStripeInvoice()->total / 100 : 0.0;
                } catch (\Throwable $e) {
                    $charged = 0.0;
                }
            }

            // Decreases → scheduled to the period boundary; cap tightens now via snapshot.
            $scheduled = [];
            if (! empty($decreases)) {
                [$fraction, $renewal] = $this->periodFraction($sub);
                $effectiveAt = $sub ? $this->periodEndCarbon($sub, $cycle) : now();
                foreach ($decreases as $key => $target) {
                    PendingDowngrade::updateOrCreate(
                        ['tenant_id' => $tenant->getKey(), 'resource_key' => $key],
                        ['target_qty' => $target, 'effective_at' => $effectiveAt, 'applied_at' => null],
                    );
                    $scheduled[] = ['key' => $key, 'target' => $target, 'effective_at' => $effectiveAt->toDateString()];
                }
            }

            // Re-mirror: increases live now, pending reductions tighten the cap.
            $this->snapshots->sync($tenant, true);
            $this->storagePool->checkAndAlert();

            return ['charged' => round($charged, 2), 'scheduled' => $scheduled];
        });
    }

    // ── Renewal: apply reductions whose period boundary has passed (idempotent) ───────
    public function applyDueDowngrades(): void
    {
        PendingDowngrade::due()->get()->groupBy('tenant_id')->each(function ($rows, $tenantId) {
            $tenant = Tenant::model()::find($tenantId);
            if (! $tenant) {
                PendingDowngrade::where('tenant_id', $tenantId)->update(['applied_at' => now()]);

                return;
            }
            try {
                tenancy()->central(function () use ($tenant, $rows) {
                    $sub = $tenant->subscription('default');
                    $plan = $this->snapshots->resolvePlan($tenant, $sub);
                    if ($sub && $plan) {
                        $cycle = $this->snapshots->resolveCycle($plan, $sub) ?? 'monthly';
                        $col = $cycle === 'annual' ? 'stripe_price_annual_id' : 'stripe_price_monthly_id';
                        $current = $this->snapshots->resolveAddonQuantities($plan, $sub);
                        $target = $current;
                        foreach ($rows as $pd) {
                            $target[$pd->resource_key] = (int) $pd->target_qty;
                        }
                        $prices = [$plan->{$col} => ['quantity' => 1]];
                        foreach ($plan->resources as $r) {
                            $pid = $r->pivot->{$col};
                            $q = max(0, (int) ($target[$r->key] ?? 0));
                            if ($pid && $q > 0) {
                                $prices[$pid] = ['quantity' => $q];
                            }
                        }
                        // No proration — this is the clean cycle boundary; next invoice bills the lower qty.
                        $sub->noProrate()->swap($prices);
                    }
                    $rows->each->update(['applied_at' => now()]);
                    $this->snapshots->sync($tenant, true);
                });
            } catch (\Throwable $e) {
                report($e); // leave un-applied; the scheduler retries next run
            }
        });
    }

    // ── helpers ───────────────────────────────────────────────────────────────────────
    private function usage(): array
    {
        $used = [];
        foreach (config('landlord.resources', []) as $key => $model) {
            $used[$key] = (int) $model::count();
        }
        if ($storage = config('landlord.storage')) {
            $bytes = (int) $storage['model']::sum($storage['column']);
            // Report usage in the plan's configured storage unit (cached in the snapshot).
            $unit = EntitlementSnapshot::current()?->storage_unit ?: 'MB';
            $used[$storage['resource']] = (int) ceil($bytes / Entitlements::unitBytes($unit));
        }

        return $used;
    }

    // Graduated cost (cents) of the single next unit above `$from`.
    private function stepCents(array $tiers, int $from): int
    {
        return GraduatedPricing::price($tiers, $from + 1) - GraduatedPricing::price($tiers, $from);
    }

    // [remaining fraction of the current period (0..1), renewal date string|null].
    private function periodFraction($sub): array
    {
        if (! $sub) {
            return [1.0, null];
        }
        ['start' => $start, 'end' => $end] = $this->stripePeriod($sub);
        $renewal = $end ? Carbon::createFromTimestamp($end)->toDateString() : null;
        if (! $start || ! $end || $end <= $start) {
            return [1.0, $renewal];
        }
        $now = now()->timestamp;

        return [max(0.0, min(1.0, ($end - $now) / ($end - $start))), $renewal];
    }

    // Current period [start, end] as unix timestamps. Handles the newer Stripe API where
    // the period moved from the subscription onto its items; nulls if unavailable.
    private function stripePeriod($sub): array
    {
        try {
            $s = $sub->asStripeSubscription();
            $item = $s->items->data[0] ?? null;
            $start = $s->current_period_start ?? ($item->current_period_start ?? null);
            $end = $s->current_period_end ?? ($item->current_period_end ?? null);

            return ['start' => $start ? (int) $start : null, 'end' => $end ? (int) $end : null];
        } catch (\Throwable $e) {
            return ['start' => null, 'end' => null];
        }
    }

    // Current-period end as Carbon, falling back to one billing cycle from now if Stripe
    // doesn't expose it (so a scheduled reduction always has a sane effective date).
    private function periodEndCarbon($sub, string $cycle): Carbon
    {
        $end = $this->stripePeriod($sub)['end'];

        return $end ? Carbon::createFromTimestamp($end) : ($cycle === 'annual' ? now()->addYear() : now()->addMonth());
    }
}
