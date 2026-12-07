<?php

namespace Apex\Landlord\Console;

use Apex\Landlord\Core\Licence\LicenceService;
use Illuminate\Console\Command;

/**
 * Licence enforcement (U15-15): grace ran out without payment → automatic Billing suspension;
 * about a day before → one reminder. No webhook fires when grace ends, hence a schedule
 * (hourly, registered by the package).
 */
class EnforceGraceCommand extends Command
{
    protected $signature = 'billing:enforce-grace';

    protected $description = 'Suspend tenants whose payment grace has run out, and remind those about to';

    public function handle(LicenceService $licence): int
    {
        $done = $licence->enforce();
        $this->info('Lapsed: '.(implode(', ', $done['lapsed']) ?: 'none').'. Reminded: '.(implode(', ', $done['reminded']) ?: 'none').'.');

        return self::SUCCESS;
    }
}
