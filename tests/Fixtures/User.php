<?php

namespace Apex\Landlord\Tests\Fixtures;

use Apex\Autentica\Core\Traits\HasGroups;
use Apex\Autentica\Core\Traits\HasPermissions;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** The host's user model: Laravel's `hashed` password cast (the double-hash trap) and apex-autentica's traits. */
class User extends Authenticatable
{
    use HasGroups, HasPermissions, Notifiable;

    /** Who may manage billing in a tenant (BillingAccess asks isSuperAdmin): set per test. */
    public static bool $billingManager = false;

    public function isSuperAdmin(): bool
    {
        return static::$billingManager;
    }

    protected $guarded = [];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'email_verified_at' => 'datetime'];
    }
}
