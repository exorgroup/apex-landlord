<?php

namespace Apex\Landlord\Console;

use Apex\Landlord\Core\Billing\ResourceBilling;
use Illuminate\Console\Command;

/**
 * Apply self-serve resource reductions that have reached their renewal boundary: the Stripe
 * quantity drops here (the entitlement cap already tightened when they were requested).
 * Idempotent. Scheduled hourly by the package.
 */
class ApplyDueDowngradesCommand extends Command
{
    protected $signature = 'billing:apply-downgrades';

    protected $description = 'Apply scheduled resource reductions that are due';

    public function handle(ResourceBilling $billing): int
    {
        $billing->applyDueDowngrades();
        $this->info('Due downgrades applied.');

        return self::SUCCESS;
    }
}
