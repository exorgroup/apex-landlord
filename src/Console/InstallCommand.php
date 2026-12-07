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
            'Run `php artisan migrate` for the central database.',
        ]);

        return self::SUCCESS;
    }
}
