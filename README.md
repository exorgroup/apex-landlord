# Apex Landlord

The multi-tenant SaaS layer for Laravel apps: **database-per-tenant tenancy** (stancl, subdomain
identification), a **plans / features / resources catalogue**, **Stripe billing** (Cashier),
**entitlements** (tenant-DB snapshot + hard-cap quotas), and the **landlord console**: Inertia +
Vue screens on [Apex UI](https://github.com/exorgroup/apex-ui).

Each app installs its own landlord: its own central database, landlord domain and Stripe
account. Extracted from APEX Pando. The plan and status are in [PLAN.md](PLAN.md).

> **Status:** v0.1 — backend and screens complete (L1–L4); being proven on a blank app (L5). See [PLAN.md](PLAN.md).

## Requirements

- PHP 8.2+, Laravel 12
- Always database-per-tenant (no single-database mode)
- [apex-autentica](https://github.com/exorgroup/apex-autentica) for landlord operators, groups and
  permissions (screens from apex-autentica-ui)
- [apex-locale](https://github.com/exorgroup/apex-locale) for VAT bands, currencies and Money
- Apex UI registered in the host's Vue app (`npm install @exorgroup/apex-ui`)

## Setting up a host

The order that works on a blank Laravel 12 app (proven in L5). Each step says what breaks without it.

### 1. Install

The apex-* packages are private: add them to `composer.json` `repositories` (`vcs`, `no-api`, as in
this package's own `composer.json`: apex-landlord, apex-autentica, apex-autentica-ui, apex-locale,
apex-signature). Then:

```bash
composer require exorgroup/apex-landlord tightenco/ziggy
php artisan apex-landlord:install
```

In `.env`, **before the first migrate**:

```dotenv
DB_CONNECTION=mysql                  # tenants get their own MySQL/MariaDB database and user
LANDLORD_CENTRAL_DOMAINS=example.com # the first hosts the console; tenants are acme.example.com
LANDLORD_TABLE_PREFIX=ll_            # optional; decide now (changing it later means renaming tables)
```

The package sets stancl's tenancy for you (no need to publish stancl's config): the central domains,
a MySQL user per tenant allowed only its own database, and no per-tenant `asset()` URLs (which would
break Vite's assets on tenant domains). Then `php artisan migrate`.

### 2. The user model and the first operator

```php
use Apex\Autentica\Core\Traits\{HasGroups, HasPermissions};
class User extends Authenticatable { use HasGroups, HasPermissions, /* … */; }
```

```bash
php artisan apex-landlord:operator you@example.com --name="Your Name"   # a Landlord Administrators member
```

### 3. Stripe

`STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` (Cashier), a webhook to `/stripe/webhook`, and
after creating plans: `php artisan billing:sync-stripe`. Without the sync a paid signup cannot take
payment (the customer is put on Free and the operators are told).

### 4. Front end (Inertia + Vue + apex-ui)

```bash
npm install vue "@inertiajs/vue3@^2.3" @vitejs/plugin-vue animate.css \
  "@exorgroup/apex-ui@github:exorgroup/apex-ui#v0.5.2" \
  prosemirror-commands prosemirror-history prosemirror-inputrules prosemirror-keymap prosemirror-model \
  prosemirror-schema-list prosemirror-state prosemirror-tables prosemirror-transform prosemirror-view
php artisan inertia:middleware
```

Live validation (Precognition) is Inertia's own `useForm` (2.3+): the deprecated
`laravel-precognition-vue-inertia` is not needed (apex-autentica-ui 0.1.4+; this version needs 0.1.5).
- **vite.config.js**: `@vitejs/plugin-vue`, `resolve.dedupe: ['vue', '@inertiajs/vue3']`, and aliases
  `@apex/landlord`, `@apex/autentica`, `@apex/autentica-ui` → `vendor/exorgroup/<package>/resources/js`,
  `ziggy-js` → `vendor/tightenco/ziggy`. The Apex packages' JS ships inside their Composer packages, so
  PHP and JS stay version-locked.
- **resources/js/app.js**: import `@exorgroup/apex-ui/tokens.css`, then `style.css`, then `animate.css`;
  `createInertiaApp` with `resolve: (name) => resolveLandlordPage(name, import.meta.glob('./Pages/**/*.vue'))`
  (the host's page of the same name wins); `.use(ZiggyVue)`, `.use(ApexUI, { can: (action, resource) =>
  useCan().can(resource, action), overlayTransition: landlordOverlayTransition })`,
  `.use(LandlordPlugin, { tenantLayout: YourTenantLayout })`. Options: `layout` (the console's),
  `guestLayout` (signed-out pages), `tenantLayout` (the tenant app's signed-in layout, for Billing),
  `t(key, default, replace)` (rewording the customer-facing texts).
- **HandleInertiaRequests** (append to the `web` group): share `auth` = `['user' => …] +
  PermissionMap::for($user)` (apex-autentica) and `flash` (`success`, `error`). The package shares its
  own extras itself (`landlordNav`, `landlordBranding`, `landlordCurrency`, `landlordMigration`,
  `landlordOwnerPassword`).
- **resources/views/app.blade.php**: `@routes` (Ziggy), the Material Symbols font, `@vite`, `@inertia`.

### 5. The tenant app

The tenant app is the host's own; the package adds `/billing` and the operator's `/impersonate` landing
to every tenant domain.

- **Tenant migrations** in `database/migrations/tenant` (stancl's path): at least `users` (with
  `sessions`, `password_reset_tokens`), plus the app's own tables. The provisioner creates the owner
  there with the host's user model. The package adds its own tenant migrations and apex-autentica's
  (autentica checks suspensions on every sign-in, in whichever database is current).
- **Tenant routes** with `InitializeTenancyBySubdomain` + `PreventAccessFromCentralDomains`. Name the
  sign-in route **`login`** (guests on a tenant domain are sent there) and sign-out **`logout`**; put
  **`landlord.tenant-active`** on the signed-in group (a suspended tenant is sent to Billing, which says
  why; `billing.*` and `logout` stay reachable). The operator's "Sign in as" lands on `/dashboard`
  (`landlord.impersonation.redirect`).
- **Limits**: map each catalogue resource to the tenant model that is counted
  (`landlord.resources` = `['projects' => App\Models\Project::class]`) and refuse writes past it:
  `if ($deny = app(Entitlements::class)->denyForResource('projects')) return back()->with('error', $deny);`
  (re-checked against the central database). Plan features: `Entitlements::has()` / the
  `landlord.feature:<key>` middleware.
- **Who manages billing** in a tenant: the user model's `isSuperAdmin()`, or the apex-autentica permission
  `landlord.billing.resource` / update.
- Keep Laravel's welcome route off tenant domains (`Route::domain(<central>)`): `/` on a tenant is the
  tenant app's.

### Upgrading

`config/landlord.php` is published, and Laravel merges package config one level deep, so a key a
later version adds inside an existing block is missing from an older published copy. Since 0.1.3 the
package completes your copy at boot, yours always winning: the route-permission map (`routes`),
`actions` and `pages` gain the package's new keys; `nav.items` gains the package's new screens (list
keys you do NOT want in `nav.hide`, rather than deleting items); and any other block gains its new
single values (e.g. `operators.avatar_disk`). New nested lists and maps are not added: compare with
`vendor/exorgroup/apex-landlord/config/landlord.php` when the CHANGELOG mentions one.
**Settings tabs.** The console's Settings page shows one tab per class in `landlord.settings.sections`
(implementing `Core\Contracts\ProvidesSettings`: label, icon, ApexForm `fields()`, `values()`,
`rules()`, `save()`). The package's Platform tab is there by default; list yours before or after it.

Run `php artisan migrate` after every upgrade: new central tables arrive as migrations (e.g. 0.1.2's
`operator_profiles`, which holds operators' first name, surname, contact details, notes and photo;
photos go to `landlord.operators.avatar_disk`, private `local` by default, served by the console).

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
