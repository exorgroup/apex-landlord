<?php

namespace Apex\Landlord\Core\Licence;

use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Support\Carbon;

/**
 * The ONE rule for a tenant's licence (update13 Part A, U15-15). Derived, never stored:
 *
 * - `active`  paid up (or free / comped);
 * - `grace`   a payment failed and grace has not run out: the service keeps running;
 * - `lapsed`  grace ran out without payment: the tenant is suspended (Billing, automatic).
 *
 * Grace starts at the first failed attempt and lasts `landlord.licence.grace_days` for the
 * subscription's cycle (2 days monthly, 5 annual by default).
 */
class LicenceState
{
    public const ACTIVE = 'active';

    public const GRACE = 'grace';

    public const LAPSED = 'lapsed';

    public static function graceDays(?string $cycle): int
    {
        $days = (array) config('landlord.licence.grace_days', []);

        return (int) ($days[$cycle ?? 'monthly'] ?? $days['monthly'] ?? 2);
    }

    public static function graceEndsAt(Tenant $tenant, ?string $cycle): ?Carbon
    {
        return $tenant->payment_failed_at
            ? Carbon::parse($tenant->payment_failed_at)->addDays(self::graceDays($cycle))
            : null;
    }

    public static function state(Tenant $tenant, ?string $cycle): string
    {
        $endsAt = self::graceEndsAt($tenant, $cycle);

        return match (true) {
            $endsAt === null => self::ACTIVE,
            $endsAt->isFuture() => self::GRACE,
            default => self::LAPSED,
        };
    }

    /**
     * Until when the service may run without hearing from the server again (players can
     * enforce this offline). Paying and paid up: the paid-through date + grace, so a paying
     * customer whose network drops never pauses. In grace or lapsed: the end of grace. Free,
     * comped or unknown: null (no expiry).
     */
    public static function validUntil(Tenant $tenant, ?string $cycle, bool $paying): ?Carbon
    {
        if (self::state($tenant, $cycle) !== self::ACTIVE) {
            return self::graceEndsAt($tenant, $cycle);
        }

        return $paying && $tenant->paid_through
            ? Carbon::parse($tenant->paid_through)->addDays(self::graceDays($cycle))
            : null;
    }

    /** A suspension the licence enforcement set (only those are lifted automatically on payment). */
    public static function isAutomaticSuspension(Tenant $tenant): bool
    {
        return $tenant->isSuspended()
            && $tenant->suspended_category === 'Billing'
            && $tenant->suspended_by === self::SYSTEM;
    }

    /** `suspended_by` of an automatic suspension. */
    public const SYSTEM = 'system';
}
