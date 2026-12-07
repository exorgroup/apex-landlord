<?php

namespace Workbench\App\Support;

use Apex\Landlord\Core\Billing\StripeSync;
use Apex\Landlord\Core\Models\Coupon;
use Apex\Landlord\Core\Models\Plan;

/** Stands in for Stripe when the workbench has no keys: saves work, nothing leaves the machine. */
class OfflineStripeSync extends StripeSync
{
    public function __construct() {}

    public function syncPlans(): int
    {
        Plan::with('resources')->get()->each(fn (Plan $plan) => $this->syncPlan($plan));

        return Plan::count();
    }

    /**
     * Placeholder price ids (`offline_…`), so the screens that depend on Stripe prices (sellable
     * quantities, the console's subscribe) show; anything that would call Stripe is refused.
     */
    public function syncPlan(Plan $plan): void
    {
        $plan->forceFill([
            'stripe_price_monthly_id' => $plan->is_free ? null : "offline_plan_{$plan->id}_m",
            'stripe_price_annual_id' => $plan->is_free ? null : "offline_plan_{$plan->id}_y",
        ])->saveQuietly();
        foreach ($plan->resources as $r) {
            $plan->resources()->updateExistingPivot($r->id, [
                'stripe_price_monthly_id' => "offline_res_{$plan->id}_{$r->id}_m",
                'stripe_price_annual_id' => "offline_res_{$plan->id}_{$r->id}_y",
            ]);
        }
    }

    public function syncCoupon(Coupon $coupon): void {}

    public function setCouponActive(Coupon $coupon, bool $active): void {}

    public function couponUsage(Coupon $coupon): array
    {
        return ['times_redeemed' => 0, 'max' => $coupon->max_redemptions];
    }

    public function couponRedeemable(Coupon $coupon): bool
    {
        return (bool) $coupon->is_active;
    }
}
