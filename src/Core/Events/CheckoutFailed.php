<?php

namespace Apex\Landlord\Core\Events;

use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A customer who chose to pay did not end up on the plan they chose. Never silent: the
 * operators are emailed, and the customer is told on their Billing page (U15-14).
 *
 * Reasons:
 * - `no_charge`         a paid plan has nothing to charge in the chosen cycle (priced 0);
 * - `no_price`          the plan has no Stripe price in this Stripe mode (run billing:sync-stripe);
 * - `session_error`     Stripe refused to create the Checkout session;
 * - `not_confirmed`     the customer returned from Checkout but the session is not paid/complete;
 * - `plan_unresolved`   paid, but no plan matches the subscription's prices;
 * - `finalize_error`    paid, but recording the subscription threw.
 */
class CheckoutFailed
{
    use Dispatchable;

    public const NO_CHARGE = 'no_charge';
    public const NO_PRICE = 'no_price';
    public const SESSION_ERROR = 'session_error';
    public const NOT_CONFIRMED = 'not_confirmed';
    public const PLAN_UNRESOLVED = 'plan_unresolved';
    public const FINALIZE_ERROR = 'finalize_error';

    public function __construct(
        public readonly Tenant $tenant,
        public readonly string $reason,
        public readonly string $detail,
        public readonly ?string $plan = null,
        public readonly ?string $cycle = null,
    ) {}

    /** Did the customer pay? (Then entitlements follow from the subscription webhook.) */
    public function paid(): bool
    {
        return in_array($this->reason, [self::PLAN_UNRESOLVED, self::FINALIZE_ERROR], true);
    }
}
