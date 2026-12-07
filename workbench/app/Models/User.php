<?php

namespace Workbench\App\Models;

use Apex\Autentica\Core\Traits\HasGroups;
use Apex\Autentica\Core\Traits\HasPermissions;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** The workbench host's user: operators centrally, tenant users in each tenant database. */
class User extends Authenticatable
{
    use HasGroups, HasPermissions, Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'email_verified_at' => 'datetime'];
    }

    /**
     * In a tenant, its owner (the first user) may manage billing: what a host's own roles decide
     * (Pando: the Super Admin). BillingAccess asks this. Centrally (operators) it is never true.
     */
    public function isSuperAdmin(): bool
    {
        return tenancy()->initialized && $this->getKey() === static::query()->min('id');
    }
}
