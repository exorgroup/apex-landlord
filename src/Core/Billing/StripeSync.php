<?php

namespace Apex\Landlord\Core\Billing;

use Apex\Landlord\Core\Models\Coupon;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Resource;
use Laravel\Cashier\Cashier;
use Stripe\StripeClient;

// Syncs our catalogue to the shared "Apex Solutions" Stripe account (MULTITENANCY.md
// §C/§4). Everything is namespaced with metadata apex_product=<landlord.stripe.product_tag> so this app
// only touches its own objects. Stripe Prices are IMMUTABLE — we store a
// `sig` (hash of the pricing inputs) in each object's metadata; on re-sync we reuse
// when the sig matches and recreate-then-archive when it changes.
//
// Annual add-on unit prices = monthly × 12 (no annual discount on add-ons — policy,
// revisit if needed). Base monthly/annual prices are the plan's explicit values.
class StripeSync
{
    private StripeClient $stripe;

    public function __construct()
    {
        $this->stripe = Cashier::stripe();
    }

    private function meta(array $extra = []): array
    {
        return array_merge(['apex_product' => (string) config('landlord.stripe.product_tag')], $extra);
    }

    private function currency(): string
    {
        return strtolower((string) config('landlord.currency.code', 'eur'));
    }

    private function cents(float|int|string $value): int
    {
        return (int) round(((float) $value) * 100);
    }

    // ── Plans → Products + Prices ────────────────────────────────
    public function syncPlans(): int
    {
        $n = 0;
        foreach (Plan::with('resources')->orderBy('sort_order')->get() as $plan) {
            $this->syncPlan($plan);
            $n++;
        }

        return $n;
    }

    public function syncPlan(Plan $plan): void
    {
        // The generic unpublished "Contact sales" placeholder has no fixed price — skip it.
        // A PUBLISHED custom plan (a bespoke Enterprise deal sold via an access code,
        // update03) DOES need Stripe products/prices, so it syncs like any other.
        if ($plan->is_custom && ! $plan->is_published) {
            return;
        }

        // Product (mutable — upsert in place). A Stripe Tax tax_code (SaaS) is applied
        // when configured so automatic tax categorises the product correctly (§4).
        $productMeta = $this->meta(['plan_id' => $plan->id, 'plan_slug' => $plan->slug]);
        $taxCode = config('landlord.stripe.tax_code');
        $productAttrs = array_filter(['name' => $plan->name, 'active' => true, 'metadata' => $productMeta, 'tax_code' => $taxCode], fn ($v) => $v !== null);
        if ($plan->stripe_product_id) {
            try {
                $this->stripe->products->update($plan->stripe_product_id, $productAttrs);
            } catch (\Throwable $e) {
                $plan->stripe_product_id = null;
            }
        }
        if (! $plan->stripe_product_id) {
            $product = $this->stripe->products->create(array_filter(['name' => $plan->name, 'metadata' => $productMeta, 'tax_code' => $taxCode], fn ($v) => $v !== null));
            $plan->stripe_product_id = $product->id;
        }

        // Base prices (flat, the plan's explicit monthly/annual values).
        $plan->stripe_price_monthly_id = $this->flatPrice($plan->stripe_product_id, $plan->stripe_price_monthly_id, $this->cents($plan->base_price_monthly), 'month');
        $plan->stripe_price_annual_id = $this->flatPrice($plan->stripe_product_id, $plan->stripe_price_annual_id, $this->cents($plan->base_price_annual), 'year');
        $plan->save();

        // Per-resource add-on prices (graduated tiered) — only when tiers exist.
        foreach ($plan->resources as $resource) {
            $tiers = json_decode($resource->pivot->tiers ?? '[]', true) ?: [];
            $monthly = $tiers ? $this->tieredPrice($plan->stripe_product_id, $resource->pivot->stripe_price_monthly_id, $tiers, 'month', 1) : null;
            $annual = $tiers ? $this->tieredPrice($plan->stripe_product_id, $resource->pivot->stripe_price_annual_id, $tiers, 'year', 12) : null;

            $plan->resources()->updateExistingPivot($resource->id, [
                'stripe_price_monthly_id' => $monthly,
                'stripe_price_annual_id' => $annual,
            ]);
        }
    }

    // ── Coupons (MULTITENANCY.md §4.1) ───────────────────────────
    // Keep the Stripe Coupon + Promotion Code in lockstep with the local coupon. Stripe
    // coupons/promo codes are immutable, so mutable bits (name, active) update in place
    // while a change to the discount/duration/code/expiry/plan restriction RECREATES
    // them (sig-based). Existing applied discounts are grandfathered on the old coupon.
    public function syncCoupon(Coupon $coupon): void
    {
        $sig = $this->couponSig($coupon);

        // Unchanged inputs → just refresh the mutable fields.
        if ($coupon->stripe_coupon_id && $coupon->stripe_promotion_code_id && $coupon->stripe_sig === $sig) {
            try {
                $this->stripe->coupons->update($coupon->stripe_coupon_id, ['name' => $coupon->name, 'metadata' => $this->meta(['coupon_id' => $coupon->id])]);
                $this->stripe->promotionCodes->update($coupon->stripe_promotion_code_id, ['active' => (bool) $coupon->is_active]);
            } catch (\Throwable $e) {
                // missing in Stripe — fall through to recreate
                $coupon->forceFill(['stripe_sig' => null])->save();
                $this->syncCoupon($coupon->refresh());
            }

            return;
        }

        // Recreate: deactivate the old promo code + delete the old coupon, then create new.
        if ($coupon->stripe_promotion_code_id) {
            try {
                $this->stripe->promotionCodes->update($coupon->stripe_promotion_code_id, ['active' => false]);
            } catch (\Throwable $e) {
            }
        }
        if ($coupon->stripe_coupon_id) {
            try {
                $this->stripe->coupons->delete($coupon->stripe_coupon_id);
            } catch (\Throwable $e) {
            }
        }

        $params = ['duration' => $coupon->duration, 'name' => $coupon->name, 'metadata' => $this->meta(['coupon_id' => $coupon->id])];
        if ($coupon->discount_type === 'percent') {
            $params['percent_off'] = (float) $coupon->percent_off;
        } else {
            $params['amount_off'] = (int) $coupon->amount_off;
            $params['currency'] = $coupon->currency ?: $this->currency();
        }
        if ($coupon->duration === 'repeating') {
            $params['duration_in_months'] = (int) $coupon->duration_in_months;
        }
        if ($products = $this->couponProductIds($coupon)) {
            $params['applies_to'] = ['products' => $products]; // restrict to specific plans
        }

        $stripeCoupon = $this->stripe->coupons->create($params);

        $promoParams = [
            'coupon' => $stripeCoupon->id,
            'code' => $coupon->code,
            'active' => (bool) $coupon->is_active,
            'metadata' => $this->meta(['coupon_id' => $coupon->id]),
        ];
        if ($coupon->max_redemptions) {
            $promoParams['max_redemptions'] = (int) $coupon->max_redemptions;
        }
        if ($coupon->expires_at) {
            $promoParams['expires_at'] = $coupon->expires_at->timestamp;
        }

        $promo = $this->stripe->promotionCodes->create($promoParams);

        $coupon->forceFill([
            'stripe_coupon_id' => $stripeCoupon->id,
            'stripe_promotion_code_id' => $promo->id,
            'stripe_sig' => $sig,
        ])->save();
    }

    public function setCouponActive(Coupon $coupon, bool $active): void
    {
        if ($coupon->stripe_promotion_code_id) {
            $this->stripe->promotionCodes->update($coupon->stripe_promotion_code_id, ['active' => $active]);
        }
    }

    // Live redemption usage for the promo code: ['times_redeemed' => int|null, 'max' => int|null].
    public function couponUsage(Coupon $coupon): array
    {
        if (! $coupon->stripe_promotion_code_id) {
            return ['times_redeemed' => 0, 'max' => $coupon->max_redemptions];
        }
        try {
            $pc = $this->stripe->promotionCodes->retrieve($coupon->stripe_promotion_code_id);

            return ['times_redeemed' => $pc->times_redeemed ?? 0, 'max' => $pc->max_redemptions];
        } catch (\Throwable $e) {
            return ['times_redeemed' => null, 'max' => $coupon->max_redemptions];
        }
    }

    // Whether the promo code can still be redeemed RIGHT NOW (live Stripe check):
    // active, not expired, and not at its redemption ceiling. Used to reject a
    // used-up/expired code at signup rather than failing later at Checkout.
    public function couponRedeemable(Coupon $coupon): bool
    {
        if (! $coupon->stripe_promotion_code_id) {
            return false;
        }
        try {
            $pc = $this->stripe->promotionCodes->retrieve($coupon->stripe_promotion_code_id);
        } catch (\Throwable $e) {
            return false;
        }

        if (! ($pc->active ?? false)) {
            return false;
        }
        if ($pc->expires_at && $pc->expires_at < now()->timestamp) {
            return false;
        }
        if ($pc->max_redemptions !== null && ($pc->times_redeemed ?? 0) >= $pc->max_redemptions) {
            return false;
        }
        // Underlying coupon may itself be exhausted/expired (coupon-level limits).
        if (isset($pc->coupon) && property_exists($pc->coupon, 'valid') && ! $pc->coupon->valid) {
            return false;
        }

        return true;
    }

    // Hash of the IMMUTABLE coupon inputs — a change forces a recreate.
    private function couponSig(Coupon $coupon): string
    {
        return md5((string) json_encode([
            $coupon->discount_type, (string) $coupon->percent_off, (int) $coupon->amount_off, $coupon->currency,
            $coupon->duration, (int) $coupon->duration_in_months, (int) $coupon->max_redemptions, $coupon->code,
            optional($coupon->expires_at)->timestamp, array_map('intval', (array) ($coupon->plan_ids ?? [])),
        ]));
    }

    // Stripe product ids for the coupon's plan restriction (empty = applies to all).
    private function couponProductIds(Coupon $coupon): array
    {
        $ids = (array) ($coupon->plan_ids ?? []);
        if (! $ids) {
            return [];
        }

        return Plan::whereIn('id', $ids)->whereNotNull('stripe_product_id')->pluck('stripe_product_id')->values()->all();
    }

    // ── Price helpers (reuse-by-signature) ───────────────────────
    private function flatPrice(string $productId, ?string $currentId, int $cents, string $interval): string
    {
        $sig = 'flat|'.$cents.'|'.$interval.'|exclusive|'.$this->currency();
        $params = [
            'product' => $productId,
            'currency' => $this->currency(),
            'unit_amount' => $cents,
            'recurring' => ['interval' => $interval],
            'tax_behavior' => 'exclusive',
        ];

        return $this->ensurePrice($currentId, $sig, $params);
    }

    private function tieredPrice(string $productId, ?string $currentId, array $tiers, string $interval, int $multiplier): string
    {
        // Stripe graduated tiers must be ascending with a single `inf` catch-all last.
        usort($tiers, function ($a, $b) {
            $au = $a['up_to'] ?? null;
            $bu = $b['up_to'] ?? null;
            if ($au === null) {
                return 1;
            }
            if ($bu === null) {
                return -1;
            }

            return $au <=> $bu;
        });

        $stripeTiers = array_map(function ($t) use ($multiplier) {
            return [
                'up_to' => ($t['up_to'] ?? null) === null ? 'inf' : (int) $t['up_to'],
                'unit_amount' => $this->cents(($t['unit_price'] ?? 0)) * $multiplier,
            ];
        }, $tiers);

        // Guarantee a catch-all: if the operator didn't add an "and above" tier,
        // reuse the top tier's price for everything beyond it.
        if ($stripeTiers && end($stripeTiers)['up_to'] !== 'inf') {
            $stripeTiers[] = ['up_to' => 'inf', 'unit_amount' => end($stripeTiers)['unit_amount']];
        }

        $sig = 'tiered|graduated|'.json_encode($stripeTiers).'|'.$interval.'|exclusive|'.$this->currency();
        $params = [
            'product' => $productId,
            'currency' => $this->currency(),
            'billing_scheme' => 'tiered',
            'tiers_mode' => 'graduated',
            'tiers' => $stripeTiers,
            'recurring' => ['interval' => $interval],
            'tax_behavior' => 'exclusive',
        ];

        return $this->ensurePrice($currentId, $sig, $params);
    }

    private function ensurePrice(?string $currentId, string $sig, array $params): string
    {
        if ($currentId) {
            try {
                $existing = $this->stripe->prices->retrieve($currentId);
                if (($existing->metadata->sig ?? null) === $sig && $existing->active) {
                    return $currentId; // unchanged
                }
                $this->stripe->prices->update($currentId, ['active' => false]); // archive old
            } catch (\Throwable $e) {
                // missing — create fresh
            }
        }

        $created = $this->stripe->prices->create($params + ['metadata' => $this->meta(['sig' => $sig])]);

        return $created->id;
    }
}
