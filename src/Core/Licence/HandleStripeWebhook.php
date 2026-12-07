<?php

namespace Apex\Landlord\Core\Licence;

use Apex\Landlord\Core\Entitlements\SnapshotService;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookHandled;

/**
 * After Cashier has processed a Stripe webhook:
 *
 * - `customer.subscription.*`  re-mirror the tenant's snapshot (a Checkout subscription landed,
 *                              or a subscription changed outside the console);
 * - `invoice.payment_failed`   start grace (U15-15);
 * - `invoice.paid`             record the paid-through date; clear grace, lift an automatic
 *                              Billing suspension.
 *
 * GO-LIVE: the LIVE webhook endpoint must subscribe to invoice.payment_failed and invoice.paid.
 */
class HandleStripeWebhook
{
    public function __construct(private SnapshotService $snapshots, private LicenceService $licence) {}

    public function handle(WebhookHandled $event): void
    {
        $type = (string) ($event->payload['type'] ?? '');
        $object = $event->payload['data']['object'] ?? [];
        $customer = $object['customer'] ?? null;
        $tenant = $customer ? Cashier::findBillable($customer) : null;

        if (! $tenant) {
            return;
        }

        match (true) {
            str_starts_with($type, 'customer.subscription.') => $this->snapshots->sync($tenant),
            $type === 'invoice.payment_failed' => $this->licence->paymentFailed($tenant),
            $type === 'invoice.paid' => $this->licence->paid($tenant, $object['lines']['data'][0]['period']['end'] ?? $object['period_end'] ?? null),
            default => null,
        };
    }
}
