<?php

namespace Apex\Landlord\Console;

use Apex\Landlord\Core\Operators\LandlordResources;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Create (or find) a central landlord operator and make them a Landlord Administrator: the
 * first account on a new install, and the recovery path. Re-running it also re-syncs the
 * administrators group with every landlord resource (after an upgrade added some).
 */
class OperatorCommand extends Command
{
    protected $signature = 'apex-landlord:operator {email} {--name= : Name for a new operator} {--password= : Password for a new operator (default: a random one, printed)}';

    protected $description = 'Create or promote a landlord operator to Landlord Administrators';

    public function handle(): int
    {
        $model = config('auth.providers.users.model');
        $email = strtolower(trim((string) $this->argument('email')));

        $user = $model::where('email', $email)->first();
        if (! $user) {
            $password = $this->option('password') ?: Str::password(16);
            $user = $model::forceCreate([
                'name' => $this->option('name') ?: Str::before($email, '@'),
                'email' => $email,
                'password' => Hash::make($password),
            ]);
            $this->info("Created operator {$email}.");
            if (! $this->option('password')) {
                $this->line("Temporary password: {$password}");
            }
        }

        if (! method_exists($user, 'joinGroup')) {
            $this->error("{$model} must use apex-autentica's HasGroups and HasPermissions traits.");

            return self::FAILURE;
        }

        $user->joinGroup(LandlordResources::administrators());
        $user->clearPermissionCache();
        $this->info("{$email} is a ".LandlordResources::ADMIN_GROUP.' member.');

        return self::SUCCESS;
    }
}
