<?php

namespace Apex\Landlord\Core\Operators;

use Apex\Landlord\Core\Events\CheckoutFailed;
use Apex\Landlord\Core\Jobs\NotifyOperators;
use Illuminate\Support\Facades\Log;

/**
 * Makes a failed checkout loud (U15-14): an error in the log and the
 * `operator_checkout_failed` email to the operators, with what to do about it.
 * Never throws: it runs inside the customer's signup request.
 */
class AlertOnCheckoutFailed
{
    private const ACTIONS = [
        CheckoutFailed::NO_CHARGE => 'The plan is not free but costs nothing in this cycle: give it a price (or mark it free), then ask the customer to choose it again from their Billing page.',
        CheckoutFailed::NO_PRICE => 'Run `php artisan billing:sync-stripe` in THIS Stripe mode (test/live), then ask the customer to choose the plan again from their Billing page.',
        CheckoutFailed::SESSION_ERROR => 'Check the Stripe dashboard and the application log for the error, then ask the customer to try again from their Billing page.',
        CheckoutFailed::NOT_CONFIRMED => 'The customer came back from Checkout without a completed payment. Check the Stripe dashboard for this customer.',
        CheckoutFailed::PLAN_UNRESOLVED => 'The customer PAID, but no plan matches the subscription\'s prices. Check the plan\'s Stripe prices; the subscription webhook corrects the entitlements once they match.',
        CheckoutFailed::FINALIZE_ERROR => 'The customer PAID, but recording the subscription failed. Check the application log; the subscription webhook normally corrects it.',
    ];

    public function handle(CheckoutFailed $event): void
    {
        try {
            $context = ['tenant' => $event->tenant->getKey(), 'reason' => $event->reason, 'plan' => $event->plan, 'cycle' => $event->cycle, 'detail' => $event->detail];
            Log::error('Checkout failed: the customer is not on the plan they chose.', $context);

            NotifyOperators::dispatchAfterResponse('operator_checkout_failed', [
                'tenant' => (string) $event->tenant->getKey(),
                'plan' => $event->plan ?? '—',
                'cycle' => $event->cycle ?? '—',
                'reason' => $event->reason,
                'detail' => $event->detail,
                'action' => self::ACTIONS[$event->reason] ?? '',
            ], [
                ['Workspace', (string) $event->tenant->getKey()],
                ['Plan', $event->plan ?? '—'],
                ['Paid', $event->paid() ? 'Yes' : 'No'],
                ['Reason', $event->reason],
            ], $this->tenantUrl($event));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function tenantUrl(CheckoutFailed $event): ?string
    {
        try {
            return route('landlord.tenants.show', $event->tenant->getKey());
        } catch (\Throwable) {
            return null;
        }
    }
}
