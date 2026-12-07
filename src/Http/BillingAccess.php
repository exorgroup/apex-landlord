<?php

namespace Apex\Landlord\Http;

/**
 * Who may manage a tenant's billing (Billing page actions, resource add-ons): the user
 * model's own isSuperAdmin() when it has one (Pando's spatie Super Admin), otherwise
 * apex-autentica `update` on `landlord.billing.resource` (default `billing`).
 */
class BillingAccess
{
    public static function canManage($user): bool
    {
        if (! $user) {
            return false;
        }
        if (method_exists($user, 'isSuperAdmin')) {
            return (bool) $user->isSuperAdmin();
        }

        return method_exists($user, 'hasPermission')
            && $user->hasPermission((string) config('landlord.billing.resource', 'billing'), 'update');
    }
}
