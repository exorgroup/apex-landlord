<?php

namespace Apex\Landlord\Console;

use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'apex-landlord:install {--force : Overwrite a config already published}';

    protected $description = 'Publish the Apex Landlord config and print the remaining host steps';

    public function handle(): int
    {
        $this->call('vendor:publish', array_filter([
            '--tag' => 'landlord-config',
            '--force' => $this->option('force') ?: null,
        ]));

        $this->newLine();
        $this->components->info('Apex Landlord installed. Before the first migrate:');
        $this->components->bulletList([
            'Set LANDLORD_TABLE_PREFIX if the default (ll_) is not wanted. Decide now; changing it later means renaming tables.',
            'Set LANDLORD_CENTRAL_DOMAINS (e.g. example.com): the first hosts the console; tenants are its subdomains.',
            'Run `php artisan migrate` for the central database.',
        ]);

        $this->components->info('Then (README, "Setting up a host"):');
        $this->components->bulletList([
            'The user model: apex-autentica\'s HasGroups + HasPermissions traits.',
            'An operator: `php artisan apex-landlord:operator you@example.com`.',
            'Stripe: STRIPE_KEY / STRIPE_SECRET / STRIPE_WEBHOOK_SECRET, then `php artisan billing:sync-stripe`.',
            'Front end: tightenco/ziggy, the npm packages, the Vite aliases, app.js (LandlordPlugin), HandleInertiaRequests.',
            'The tenant app: database/migrations/tenant (users …), tenant routes with a `login` and a `logout` route and landlord.tenant-active, landlord.resources.',
        ]);

        return self::SUCCESS;
    }
}
