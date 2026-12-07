<?php

namespace Apex\Landlord\Core\Models;

use Illuminate\Database\Eloquent\Model as Eloquent;

/**
 * Base for every CENTRAL Landlord model.
 *
 * - Tables carry the configurable prefix (`landlord.table_prefix`, default `ll_`):
 *   `Plan` → `ll_plans`. A model that names its own `$table` gets the prefix too,
 *   unless it already starts with it. With the prefix '' (Pando) the tables keep
 *   their unprefixed names.
 * - Always the central connection, even when queried inside a tenant context
 *   (`$tenant->run()` / an identified request); otherwise a catalogue read from a
 *   tenant request would hit the tenant database.
 *
 * Soft deletes are NOT forced here, unlike apex-till: entity models (plans,
 * features, resources, coupons) `use SoftDeletes` themselves, while records such
 * as pending signups and terms acceptances are plain rows.
 *
 * Tables owned by stancl/tenancy (tenants, domains, impersonation tokens) and by
 * Cashier (subscriptions, subscription_items) keep those packages' names.
 */
abstract class Model extends Eloquent
{
    public static function prefix(): string
    {
        return (string) config('landlord.table_prefix', 'll_');
    }

    /** A table name with the prefix applied, for migrations, pivots and raw queries. */
    public static function prefixed(string $table): string
    {
        $prefix = static::prefix();

        return $prefix === '' || str_starts_with($table, $prefix) ? $table : $prefix.$table;
    }

    public function getTable(): string
    {
        return static::prefixed(parent::getTable());
    }

    public function getConnectionName()
    {
        return static::centralConnection();
    }

    /** stancl's central connection name (null = the default connection). */
    public static function centralConnection(): ?string
    {
        return config('tenancy.database.central_connection');
    }
}
