<?php

namespace Apex\Landlord\Console;

use Apex\Landlord\Core\Billing\StripeSync;
use Illuminate\Console\Command;

/**
 * Push the plan catalogue to Stripe (Products/Prices). Run it in EVERY Stripe mode the app uses:
 * Pando's go-live bug was this command not having been run in live mode, so checkout found no
 * prices. VAT is Stripe Tax: there are no Tax Rates to sync.
 */
class SyncStripeCommand extends Command
{
    protected $signature = 'billing:sync-stripe';

    protected $description = 'Sync plans (Products/Prices) to the Stripe account';

    public function handle(StripeSync $sync): int
    {
        $this->info('Syncing plans → Stripe Products/Prices…');
        $this->info('  '.$sync->syncPlans().' plans synced.');
        $this->info('Done.');

        return self::SUCCESS;
    }
}
