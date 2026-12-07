<?php

return [

    /*
    | Prefix for every table this package owns (house convention: apex-till → pos_,
    | apex-autentica → au10_). A NEW app keeps the default. An app that already has
    | these tables unprefixed (Pando, which this package was extracted from) sets ''
    | so nothing in its live schema moves. Decide once, before the first migrate:
    | changing it later means renaming tables yourself.
    */
    'table_prefix' => env('LANDLORD_TABLE_PREFIX', 'll_'),

    /*
    | The product's name as customers see it: `{{ app }}` in email templates, page titles.
    */
    'branding' => [
        'name' => env('LANDLORD_APP_NAME', env('APP_NAME', 'Laravel')),
        'company' => env('LANDLORD_COMPANY', 'EXOR Group Ltd'),
        // Absolute URL: email clients cannot resolve relative paths.
        'logo_url' => env('LANDLORD_LOGO_URL'),
    ],

    /*
    | Money shown to people (plan-change emails, reports). Stripe itself is told the
    | currency per price by the billing layer.
    */
    'currency' => [
        'code' => env('LANDLORD_CURRENCY', 'eur'),
        'symbol' => env('LANDLORD_CURRENCY_SYMBOL', '€'),
    ],

    /*
    | Resource → TENANT-database model whose row count is that resource's usage, for
    | the Entitlements service's quota checks. Keys are catalogue resource keys.
    |   'displays' => App\Models\Display::class,
    */
    'resources' => [],

    /*
    | Storage is a resource whose ceiling is in the plan's unit (MB by default) and whose
    | usage is a byte sum: `resource` is the catalogue key holding the limit; `model` +
    | `column` measure the bytes used (a `countsTowardStorage` scope is honoured).
    | null = the app sells no storage.
    |   ['resource' => 'storage', 'model' => App\Models\Media::class, 'column' => 'size_bytes']
    */
    'storage' => null,

    /*
    | Host data carried in every tenant's entitlement snapshot: classes implementing
    | Core\Contracts\ExtendsSnapshot.
    */
    'snapshot' => [
        'extensions' => [],
    ],

    /*
    | Host counts added to the daily platform metrics (`platform_metrics.extras`): classes
    | implementing Core\Contracts\CollectsMetrics.
    */
    'metrics' => [
        'collectors' => [],
    ],

    /*
    | Inertia page names the controllers render (D17, layer 3). The package ships a default
    | page for each; a host page of the same name wins, or point a key at another page.
    */
    'pages' => [
        'login' => 'Landlord/Auth/Login',
        'forgot_password' => 'Auth/ForgotPassword',
        'reset_password' => 'Auth/ResetPassword',
        'dashboard' => 'Landlord/Dashboard',
        'tenants' => 'Landlord/Tenants/Index',
        'tenant' => 'Landlord/Tenants/Show',
        'plans' => 'Landlord/Plans/Index',
        'features' => 'Landlord/Catalog/Features',
        'resources' => 'Landlord/Catalog/Resources',
        'coupons' => 'Landlord/Coupons/Index',
        'subscriptions' => 'Landlord/Subscriptions/Index',
        'invoices' => 'Landlord/Invoices/Index',
        'sales_report' => 'Landlord/SalesReport/Index',
        'email_templates' => 'Landlord/EmailTemplates/Index',
        'legal' => 'Landlord/Legal/Index',
        'legal_edit' => 'Landlord/Legal/Edit',
        'operators' => 'Landlord/Users/Index',
        'settings' => 'Landlord/Settings/Index',
        'signup' => 'Signup/Index',
        'signup_sent' => 'Signup/Sent',
        'billing' => 'Billing/Index',
    ],

    /*
    | The console menu (shared to every console page as `landlordNav`). An item is shown only
    | if its route exists and the operator may read its resource. Hosts add items in `extra`
    | (placed by `section`); icons are Material Symbols names.
    */
    'nav' => [
        'sections' => ['', 'Tenants', 'Billing', 'Tax', 'Catalogue', 'Administration', 'System'],
        'items' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'landlord.dashboard', 'resource' => 'landlord_dashboard', 'section' => ''],
            ['key' => 'tenants', 'label' => 'All Tenants', 'icon' => 'apartment', 'route' => 'landlord.tenants.index', 'resource' => 'landlord_tenants', 'section' => 'Tenants'],
            ['key' => 'plans', 'label' => 'Plans & Packages', 'icon' => 'workspace_premium', 'route' => 'landlord.plans.index', 'resource' => 'landlord_plans', 'section' => 'Billing'],
            ['key' => 'subscriptions', 'label' => 'Subscriptions', 'icon' => 'autorenew', 'route' => 'landlord.subscriptions.index', 'resource' => 'landlord_subscriptions', 'section' => 'Billing'],
            ['key' => 'invoices', 'label' => 'Invoices', 'icon' => 'receipt_long', 'route' => 'landlord.invoices.index', 'resource' => 'landlord_invoices', 'section' => 'Billing'],
            ['key' => 'coupons', 'label' => 'Coupons', 'icon' => 'local_offer', 'route' => 'landlord.coupons.index', 'resource' => 'landlord_coupons', 'section' => 'Billing'],
            ['key' => 'sales-report', 'label' => 'Sales report', 'icon' => 'bar_chart', 'route' => 'landlord.sales-report.index', 'resource' => 'landlord_sales_report', 'section' => 'Tax'],
            ['key' => 'features', 'label' => 'Features', 'icon' => 'tune', 'route' => 'landlord.features.index', 'resource' => 'landlord_catalog', 'section' => 'Catalogue'],
            ['key' => 'resources', 'label' => 'Resources', 'icon' => 'database', 'route' => 'landlord.resources.index', 'resource' => 'landlord_catalog', 'section' => 'Catalogue'],
            ['key' => 'users', 'label' => 'Operators', 'icon' => 'group', 'route' => 'landlord.users.index', 'resource' => 'landlord_operators', 'section' => 'Administration'],
            // apex-autentica-ui's screen (its route is `admin.roles`, its resource `groups`).
            ['key' => 'groups', 'label' => 'Groups & permissions', 'icon' => 'admin_panel_settings', 'route' => 'admin.roles.index', 'resource' => 'groups', 'section' => 'Administration'],
            ['key' => 'legal', 'label' => 'Legal documents', 'icon' => 'gavel', 'route' => 'landlord.legal.index', 'resource' => 'landlord_legal', 'section' => 'System'],
            ['key' => 'email-templates', 'label' => 'Email templates', 'icon' => 'mail', 'route' => 'landlord.email-templates.index', 'resource' => 'landlord_email_templates', 'section' => 'System'],
            ['key' => 'settings', 'label' => 'Settings', 'icon' => 'settings', 'route' => 'landlord.settings.index', 'resource' => 'landlord_settings', 'section' => 'System'],
        ],
        // e.g. ['key' => 'releases', 'label' => 'Player releases', 'icon' => 'download', 'route' => 'landlord.releases.index', 'resource' => 'landlord_releases', 'section' => 'System']
        'extra' => [],
        // Keys of items NOT to show (the package's or yours). Package items a published copy of this
        // file lacks are added at boot (a later version's new screens), so remove one here, not by
        // deleting it from `items`.
        'hide' => [],
    ],

    /*
    | The console's tenant page: extra tabs (classes implementing Core\Contracts\ProvidesTenantTab).
    */
    'tenant' => [
        'tabs' => [],
    ],

    /*
    | The console's Settings page: one tab per class implementing Core\Contracts\ProvidesSettings,
    | in this order. The package's Platform tab (storage pool, licence report email) is one; a host
    | adds its own, e.g. Pando's tenant Security and Media baseline. Field keys are unique across tabs.
    */
    'settings' => [
        'sections' => [\Apex\Landlord\Core\Settings\PlatformSettings::class],
    ],

    /*
    | Landlord dashboard. `stats`: extra headline cards over the metric collectors' values,
    | e.g. ['key' => 'active_displays', 'label' => 'Active displays', 'icon' => 'tv'].
    | `usage_resource`: the resource shown as used/cap per recent tenant (a `resources` key).
    | `feature_icons`: feature key → icon. Icons are ApexIcon (Material Symbols) names.
    */
    'dashboard' => [
        'stats' => [],
        'usage_resource' => null,
        'feature_icons' => [],
    ],

    /*
    | HTTP. `central`: the console, operator auth, signup and public legal pages (primary
    | central domain; legal on every one). `tenant`: Billing + the impersonation landing on
    | tenant subdomains. Turn one off to supply your own routes.
    */
    'http' => [
        'central' => true,
        'tenant' => true,
    ],

    // Extra middleware on the tenant Billing routes, after `auth` (e.g. an account-active check).
    'tenant_middleware' => [],

    // Where an operator lands in the tenant app after impersonating a user.
    'impersonation' => [
        'redirect' => '/dashboard',
    ],

    // Tenant billing managers without an isSuperAdmin() method: apex-autentica `update` on this resource.
    'billing' => [
        'resource' => 'billing',
    ],

    // The public legal page view (receives label, title, version, effectiveDate, body, related).
    'legal' => [
        'view' => 'landlord::legal.show',
    ],

    // A class with t(key, default, replace) overriding the tenant screens' texts (Pando: UiStrings).
    'strings' => [
        'resolver' => null,
    ],

    /*
    | Tenancy. `wire` registers the stancl event map (provisioning/deletion pipelines,
    | bootstrapping, middleware priority): leave it on and do NOT publish stancl's own
    | TenancyServiceProvider. The package also adds its tenant migrations to stancl's paths.
    */
    'tenancy' => [
        'wire' => true,

        // The central domains, comma-separated: the FIRST hosts the console, signup and legal
        // pages; tenants are subdomains of it (acme.example.com). Empty = stancl's own setting
        // (whose default starts with 127.0.0.1, which cannot have subdomains).
        'central_domains' => env('LANDLORD_CENTRAL_DOMAINS'),

        // Each tenant database gets its own MySQL / MariaDB user, allowed only that database.
        'scoped_database_users' => env('LANDLORD_SCOPED_DATABASE_USERS', true),

        // stancl's per-tenant asset() URLs (/tenancy/assets/…). Off: the app's built JS and CSS
        // (Vite) are the same for every tenant, and that route cannot serve them.
        'tenant_asset_urls' => false,
    ],

    /*
    | Provisioning. `jobs` run after the package's own (CreateDatabase → MigrateDatabase →
    | SyncTenantSnapshot), each constructed with the tenant, e.g. seeding default content.
    | Roles and the owner are NOT jobs: bind Core\Contracts\SeedsTenant.
    */
    'provisioning' => [
        'jobs' => [],
        'queued' => false,
    ],

    /*
    | Register the package's schedule: tenants:reconcile (daily), metrics:snapshot (23:55),
    | billing:apply-downgrades (hourly). The host still runs `schedule:run`.
    */
    'schedule' => true,

    /*
    | Operator alerts (enrolments, subscription changes, storage pool). The default
    | OperatorDirectory sends every alert to these addresses.
    */
    'operators' => [
        // Load apex-autentica's Core tables into the CENTRAL database (operators, groups).
        'autentica_migrations' => true,
        'emails' => array_filter(explode(',', (string) env('LANDLORD_OPERATOR_EMAILS', ''))),
        // Operator photos: a private disk by default (served through the console's own route).
        'avatar_disk' => env('LANDLORD_OPERATOR_AVATAR_DISK', 'local'),
        'avatar_directory' => 'landlord/avatars',
    ],

    /*
    | Stripe. `product_tag` is written to every customer's metadata (`apex_product`) so
    | that, on a Stripe account shared by several products, each app only ever touches
    | its own objects. Pando's is `pando`. Set it before the first customer is created.
    */
    'stripe' => [
        'product_tag' => env('LANDLORD_STRIPE_PRODUCT_TAG', 'apex'),
        // Stripe Tax product tax code applied to plan products (e.g. txcd_10103001 SaaS).
        'tax_code' => env('LANDLORD_STRIPE_TAX_CODE', env('STRIPE_TAX_CODE')),
    ],

    /*
    | Licence enforcement (U15-15). Grace after the FIRST failed payment, by cycle; then the
    | tenant is suspended (Billing, automatic) until it pays. `report_email`: the default
    | landlord address for billing alerts when a tenant has none (the `licence_report_email`
    | platform setting overrides it; the operators are the last resort).
    */
    'licence' => [
        'grace_days' => ['monthly' => 2, 'annual' => 5],
        'report_email' => env('LANDLORD_LICENCE_REPORT_EMAIL'),
    ],

    /*
    | Plan changes for existing subscribers: the new entitlements apply at the next renewal,
    | or after this notice for tenants without a paid subscription. `change_immediate` (DEV
    | ONLY) applies them at once.
    */
    'plans' => [
        'change_notice_days' => (int) env('LANDLORD_PLAN_CHANGE_NOTICE_DAYS', 30),
        'change_immediate' => (bool) env('LANDLORD_PLAN_CHANGE_IMMEDIATE', false),
    ],

    /*
    | VAT. Stripe Tax computes it at checkout (by customer location, EU reverse charge).
    | This is only for the sales report: the seller's home country (its name and standard
    | rate come from apex-locale) and that country's VAT-return boxes. Defaults: Malta.
    */
    'vat' => [
        'home_country' => env('LANDLORD_VAT_COUNTRY', 'MT'),
        'return_boxes' => [
            'domestic' => '18 → 23',
            'eu_reverse' => '1',
            'oss' => 'OSS',
            'outside_scope' => '2',
        ],
    ],

    /*
    | The host gate's config key. The package adds its `routes` and `actions` to
    | `{gate_config}.routes` / `{gate_config}.actions`, per key, the host winning on a
    | collision (as apex-till does). With apex-autentica that key is `autentica`.
    */
    'gate_config' => 'autentica',

    /*
    | Route-name prefix → apex-autentica resource (Core\Operators\LandlordResources),
    | longest prefix wins. Read by the `landlord.gate` middleware, which REFUSES a guarded
    | route it cannot map. Also merged into `{gate_config}.routes` for a host gate.
    */
    'routes' => [
        'landlord.dashboard' => 'landlord_dashboard',
        'landlord.tenants' => 'landlord_tenants',
        'landlord.plans' => 'landlord_plans',
        'landlord.features' => 'landlord_catalog',
        'landlord.resources' => 'landlord_catalog',
        'landlord.coupons' => 'landlord_coupons',
        'landlord.subscriptions' => 'landlord_subscriptions',
        'landlord.invoices' => 'landlord_invoices',
        'landlord.sales-report' => 'landlord_sales_report',
        'landlord.email-templates' => 'landlord_email_templates',
        'landlord.legal' => 'landlord_legal',
        'landlord.users' => 'landlord_operators',
        'landlord.settings' => 'landlord_settings',
        'admin.roles' => 'groups',   // apex-autentica-ui's Groups & permissions, behind this gate
        'landlord.media' => 'landlord_operators',
    ],

    /*
    | Route name → action, where the HTTP verb (GET read, POST create, PUT/PATCH update,
    | DELETE delete) is not the right one. Custom actions (suspend, impersonate, bill) are
    | apex-autentica custom permissions.
    */
    'actions' => [
        'landlord.tenants.suspend' => 'suspend',
        'landlord.tenants.unsuspend' => 'suspend',
        'landlord.tenants.impersonate' => 'impersonate',
        'landlord.tenants.subscribe' => 'bill',
        'landlord.tenants.cancel' => 'bill',
        'landlord.tenants.resume' => 'bill',
        'landlord.plans.sync-stripe' => 'update',
        'landlord.plans.migrate' => 'update',
        'landlord.plans.access-codes.store' => 'update',
        'landlord.plans.access-codes.resend' => 'update',
        'landlord.plans.access-codes.revoke' => 'update',
        'landlord.features.toggle' => 'update',
        'landlord.coupons.toggle' => 'update',
        'landlord.legal.save' => 'update',
        'landlord.sales-report.export' => 'print',
        'landlord.users.block' => 'update',
        'admin.roles.rename' => 'update',
        'landlord.users.send-reset' => 'update',
        'landlord.media.store' => 'update',
        'landlord.media.discard' => 'update',
    ],

];
