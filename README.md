# Apex Landlord

The multi-tenant SaaS layer for Laravel apps: **database-per-tenant tenancy** (stancl, subdomain
identification), a **plans / features / resources catalogue**, **Stripe billing** (Cashier),
**entitlements** (tenant-DB snapshot + hard-cap quotas), and the **landlord console**: Inertia +
Vue screens on [Apex UI](https://github.com/exorgroup/apex-ui).

Each app installs its own landlord: its own central database, landlord domain and Stripe
account. Extracted from APEX Pando. The plan and status are in [PLAN.md](PLAN.md).

> **Status:** backend complete (L1–L3); screens in progress (L4). See [PLAN.md](PLAN.md).

## Requirements

- PHP 8.2+, Laravel 12
- Always database-per-tenant (no single-database mode)
- [apex-autentica](https://github.com/exorgroup/apex-autentica) for landlord operators, groups and
  permissions (screens from apex-autentica-ui)
- [apex-locale](https://github.com/exorgroup/apex-locale) for VAT bands, currencies and Money
- Apex UI registered in the host's Vue app (`npm install @exorgroup/apex-ui`)

## Installing

The apex-* packages are private VCS repositories; add them to the host's `composer.json`
`repositories` (see this package's own `composer.json`), then:

```bash
composer require exorgroup/apex-landlord
php artisan apex-landlord:install
php artisan migrate
```

**Decide the table prefix before the first migrate.** Package tables are prefixed `ll_` by default
(`LANDLORD_TABLE_PREFIX`). An app that already has these tables unprefixed sets it empty.

### Screens

The Vue screens ship inside this Composer package, so PHP and JS stay version-locked. Point Vite at
them:

```js
resolve: {
    preserveSymlinks: true,
    alias: {
        '@apex/landlord': path.resolve(__dirname, 'vendor/exorgroup/apex-landlord/resources/js'),
    },
},
```

### Screens: wiring them into a host (L4)

The screens are Inertia + Vue on [apex-ui](https://github.com/exorgroup/apex-ui). In the host:

1. **Vite aliases** (see this package's `vite.config.js`): `@apex/landlord`, `@apex/autentica`, `@apex/autentica-ui` → their
   `vendor/.../resources/js`. apex-ui is installed from npm/GitHub and used BUILT (one Vue). Install apex-ui's ProseMirror peers.
2. **app.js**: import `@exorgroup/apex-ui/tokens.css` then `style.css`; `.use(ApexUI, { can })` with `useCan()` from
   `@apex/autentica`; `.use(LandlordPlugin)` (optionally `{ layout, guestLayout, tenantLayout, t }`: the console's,
   the signed-out pages', the TENANT app's signed-in layout for the Billing page, and a `t(key, default, replace)` that
   rewords the customer-facing texts, e.g. per-tenant overrides); resolve pages with
   `resolveLandlordPage(name, import.meta.glob('./Pages/**/*.vue'))`: the host's page of the same name wins.
3. **HandleInertiaRequests**: share `auth` = `['user' => …] + PermissionMap::for($user)` (apex-autentica) and `flash`.
   The package shares its own extras itself (`landlordNav`, `landlordBranding`, `landlordCurrency`, `landlordMigration`,
   `landlordOwnerPassword`).
4. **Who manages billing** in a tenant: the user model's `isSuperAdmin()`, or the apex-autentica permission
   `landlord.billing.resource` / update (BillingAccess).
5. **Blade**: `@routes` (Ziggy) and the Material Symbols font.

Customising (D17): theme = override apex-ui's CSS variables; layout = `LandlordPlugin` option; page = a host page with
the same name (or `landlord.pages.*`); screen = wrap or replace the exported Screen.

### Workbench (developing the screens)

```bash
composer workbench     # build the demo app: SQLite, demo catalogue, 3 tenants, operator ann@example.com / password
npm install
npm run build          # or: npm run dev
composer serve         # http://localhost:8000
npm test               # Vitest (screens)
```

### Gating

The package contributes its `route → resource` entries to `autentica.routes`, merged **per key**
with the host winning on a collision. A route the gate cannot resolve passes ungated, so every
landlord route is listed in `config/landlord.php`.

## Testing

```bash
composer install
vendor/bin/pest
```

## Licence

Proprietary.
