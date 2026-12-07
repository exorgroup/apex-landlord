<?php

namespace Apex\Landlord\Core\Billing;

use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Tenant;

// update08 — shared hosted-Stripe-Checkout helper: build a tenant subscription (base plan +
// graduated resource add-ons), create the session, and mirror the paid result into Cashier's
// tables. Used by BOTH the public signup (Landlord\SignupController) and the tenant Billing
// page (BillingController) so the checkout contract lives in exactly one place.
//
// All methods assume CENTRAL context (Cashier data + the Tenant billable live centrally): the
// caller is either already central (signup) or wraps the call in tenancy()->central() (billing,
// invoked from a tenant request).
class CheckoutService
{
    // Subscription line items: base price (qty 1) + each resource add-on at its quantity.
    // $quantities is resourceKey => total quantity to bill (already includes the free-included
    // band). VAT is handled by Stripe Tax on the session, so no per-item tax rates here.
    public function lineItems(Plan $plan, string $cycle, array $quantities): array
    {
        $col = $cycle === 'annual' ? 'stripe_price_annual_id' : 'stripe_price_monthly_id';
        $items = [];

        $add = function (?string $priceId, int $qty) use (&$items) {
            if ($priceId && $qty >= 1) {
                $items[] = ['price' => $priceId, 'quantity' => $qty];
            }
        };

        $add($plan->{$col}, 1);
        foreach ($plan->resources as $r) {
            $add($r->pivot->{$col}, (int) ($quantities[$r->key] ?? 0));
        }

        return $items;
    }

    // Create a hosted Checkout session (subscription mode) with Stripe Tax + VAT id collection.
    // $opts keys: 'metadata' (session), 'subscription_metadata', 'promotion_code_id'
    // (pre-applied discount), 'allow_promotion_codes' (bool, default true — ignored when a
    // promotion code is pre-applied, since Stripe forbids combining the two).
    public function createSession(Tenant $tenant, array $lineItems, string $successUrl, string $cancelUrl, array $opts = [])
    {
        $tenant->createOrGetStripeCustomer();
        $tenant->syncStripeCustomerDetails();

        $params = [
            'mode' => 'subscription',
            'customer' => $tenant->stripe_id,
            'line_items' => $lineItems,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'subscription_data' => ['metadata' => array_filter(['apex_product' => (string) config('landlord.stripe.product_tag'), 'tenant_id' => $tenant->getKey()] + ($opts['subscription_metadata'] ?? []))],
            'metadata' => array_filter(['apex_product' => (string) config('landlord.stripe.product_tag'), 'tenant_id' => $tenant->getKey()] + ($opts['metadata'] ?? [])),
            // Stripe Tax (MULTITENANCY.md §4): compute VAT by location, collect & validate a VAT
            // number (VIES → reverse charge for valid EU B2B), save address/name to the customer.
            'automatic_tax' => ['enabled' => true],
            'tax_id_collection' => ['enabled' => true],
            'billing_address_collection' => 'required',
            'customer_update' => ['address' => 'auto', 'name' => 'auto'],
        ];

        if (! empty($opts['promotion_code_id'])) {
            $params['discounts'] = [['promotion_code' => $opts['promotion_code_id']]];
        } elseif ($opts['allow_promotion_codes'] ?? true) {
            $params['allow_promotion_codes'] = true;
        }

        return $tenant->stripe()->checkout->sessions->create($params);
    }

    // Retrieve a completed Checkout session and mirror its subscription into Cashier's tables.
    // Returns ['session' => …, 'subscription' => …] (Stripe objects), or null if the session
    // isn't paid/complete. The subscription is expanded to items.data.price.
    public function finalize(Tenant $tenant, string $sessionId): ?array
    {
        $session = $tenant->stripe()->checkout->sessions->retrieve($sessionId);
        if (! (($session->status === 'complete' || $session->payment_status === 'paid') && $session->subscription)) {
            return null;
        }

        $stripeSub = $tenant->stripe()->subscriptions->retrieve(
            $session->subscription,
            ['expand' => ['items.data.price']],
        );
        $this->syncLocalSubscription($tenant, $stripeSub);

        return ['session' => $session, 'subscription' => $stripeSub];
    }

    // Mirror a Stripe subscription into Cashier's local tables (idempotent by stripe_id) so the
    // console reflects it without waiting for the customer.subscription.* webhook. Both this and
    // the webhook upsert by stripe_id, so they don't clash.
    public function syncLocalSubscription(Tenant $tenant, $stripeSub): void
    {
        $items = $stripeSub->items->data;
        $single = count($items) === 1 ? $items[0] : null;

        $sub = $tenant->subscriptions()->updateOrCreate(
            ['stripe_id' => $stripeSub->id],
            [
                'type' => 'default',
                'stripe_status' => $stripeSub->status,
                'stripe_price' => $single?->price->id,
                'quantity' => $single ? ($single->quantity ?? 1) : null,
                'ends_at' => null,
            ],
        );

        $keep = [];
        foreach ($items as $it) {
            $sub->items()->updateOrCreate(
                ['stripe_id' => $it->id],
                [
                    'stripe_product' => is_string($it->price->product) ? $it->price->product : $it->price->product->id,
                    'stripe_price' => $it->price->id,
                    'quantity' => $it->quantity ?? 1,
                ],
            );
            $keep[] = $it->id;
        }
        $sub->items()->whereNotIn('stripe_id', $keep)->delete();
    }
}
