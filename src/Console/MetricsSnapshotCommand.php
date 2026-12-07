<?php

namespace Apex\Landlord\Console;

use Apex\Landlord\Core\Metrics\MetricsService;
use Illuminate\Console\Command;

/** Records today's platform metrics row (landlord dashboard history). Pass --backfill on install. */
class MetricsSnapshotCommand extends Command
{
    protected $signature = 'metrics:snapshot {--backfill=0 : Backfill this many past days before today}';

    protected $description = 'Snapshot platform metrics (tenants, subscriptions, MRR, collectors) for the landlord dashboard';

    public function handle(MetricsService $metrics): int
    {
        if (($days = (int) $this->option('backfill')) > 0) {
            $this->info('Backfilled '.$metrics->backfill($days).' daily metric rows.');

            return self::SUCCESS;
        }

        $m = $metrics->snapshot();
        $extras = collect($m->extras ?? [])->map(fn ($v, $k) => "{$v} {$k}")->implode(', ');
        $this->info("Snapshot {$m->date->toDateString()}: {$m->tenants} tenants, {$m->paid_subs} paid, "
            .config('landlord.currency.symbol').number_format($m->mrr_cents / 100, 2).' MRR'.($extras ? ", {$extras}" : '').'.');

        return self::SUCCESS;
    }
}
