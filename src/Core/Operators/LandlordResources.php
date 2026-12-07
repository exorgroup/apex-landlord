<?php

namespace Apex\Landlord\Core\Operators;

use Apex\Autentica\Core\Models\Group;
use Apex\Autentica\Core\Models\SystemResource;

/**
 * The landlord's protected resources in apex-autentica (central database), and the
 * protected group that holds every landlord permission.
 *
 * Identifiers are prefixed `landlord_` so they never meet a host's own (`users`, `invoices`),
 * and the module is `mod_landlord` (a module must not share its children's identifier).
 * They are the contract between `landlord.routes` and the grants: do not rename casually.
 */
class LandlordResources
{
    public const MODULE = 'mod_landlord';

    public const ADMIN_GROUP = 'Landlord Administrators';

    /** identifier => [name, custom actions beyond create/read/update/delete/print/history] */
    public const RESOURCES = [
        'landlord_dashboard' => ['Dashboard', []],
        'landlord_tenants' => ['Tenants', ['suspend', 'impersonate', 'bill']],
        'landlord_plans' => ['Plans', []],
        'landlord_catalog' => ['Catalogue (features & resources)', []],
        'landlord_coupons' => ['Coupons', []],
        'landlord_subscriptions' => ['Subscriptions', []],
        'landlord_invoices' => ['Invoices', []],
        'landlord_sales_report' => ['Sales report', []],
        'landlord_email_templates' => ['Email templates', []],
        'landlord_legal' => ['Legal documents', []],
        'landlord_operators' => ['Operators', []],
        'landlord_settings' => ['Settings', []],
    ];

    /**
     * Resources the landlord uses but does not own: apex-autentica-ui's screen checks `groups`.
     * Created only if missing (a host may already have it elsewhere in its tree).
     */
    public const SHARED_RESOURCES = ['groups' => 'Groups & permissions'];

    /** How the custom actions read on the permissions screen. */
    public const CUSTOM_LABELS = ['suspend' => 'Suspend', 'impersonate' => 'Sign in as', 'bill' => 'Manage billing'];

    /** resource => [action => label], for `autentica.permissions.custom.actions`. */
    public static function customActions(): array
    {
        return array_filter(array_map(
            fn (array $definition) => array_combine($definition[1], array_map(fn ($a) => self::CUSTOM_LABELS[$a] ?? ucfirst($a), $definition[1])) ?: [],
            self::RESOURCES,
        ));
    }

    public const STANDARD_ACTIONS = ['create', 'read', 'update', 'delete', 'print', 'history'];

    /** Create or update the module and its resources (idempotent). */
    public static function register(): void
    {
        $module = SystemResource::createOrUpdate([
            'identifier' => self::MODULE,
            'name' => 'Landlord',
            'type' => 'module',
        ]);

        $order = 0;
        foreach (self::RESOURCES as $identifier => [$name]) {
            SystemResource::createOrUpdate([
                'identifier' => $identifier,
                'name' => $name,
                'type' => 'page',
                'parent_id' => $module->id,
                'menu_order' => $order += 10,
            ]);
        }

        foreach (self::SHARED_RESOURCES as $identifier => $name) {
            if (! SystemResource::where('identifier', $identifier)->exists()) {
                SystemResource::createOrUpdate(['identifier' => $identifier, 'name' => $name, 'type' => 'page', 'parent_id' => $module->id, 'menu_order' => $order += 10]);
            }
        }
    }

    /**
     * The protected administrators group, granted every action on every landlord resource.
     * Re-running it adds what later package versions introduce.
     */
    public static function administrators(): Group
    {
        self::register();
        $group = Group::firstOrCreate(['name' => self::ADMIN_GROUP], ['description' => 'Full access to the landlord console.']);

        foreach ([...self::RESOURCES, ...array_map(fn () => [null, []], self::SHARED_RESOURCES)] as $identifier => [, $custom]) {
            $group->grantPermission(
                SystemResource::where('identifier', $identifier)->firstOrFail(),
                array_merge(self::STANDARD_ACTIONS, $custom),
            );
        }

        return $group;
    }
}
