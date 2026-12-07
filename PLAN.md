# apex-landlord — plan

> Working copy of the agreed plan. Origin and history: `apex-pando-v01/docs/update15.md`
> (the APEX Pando repo, where this package was designed and is being extracted from).
> Progress is ticked **here** from now on.

**Status:** PLAN AGREED (2026-12-07), not yet built.

Pando's multitenancy, plans/billing, entitlements and landlord console become a standalone
package, **`apex-landlord`**, that any of our Laravel apps can install. Two other apps are waiting
for it. Pando keeps the signage product and eventually consumes the package like everyone else.

---

## Decisions taken

| # | Question | Decision |
|---|---|---|
| D1 | One landlord for all products, or one per app? | **One per app.** Each app has its own central DB, landlord domain and Stripe account. So this is a **package**, not a shared service. |
| D2 | Tenancy model | **Always database-per-tenant, subdomain-identified** (stancl multi-DB). Never single-DB, so nothing to abstract: the package depends on stancl directly. |
| D3 | Frontend | Package UI is built on **apex-ui** (`exorgroup/apex-ui` / `@exorgroup/apex-ui`) and **ApexForm**, not PrimeVue/PandoForm. The landlord screens are **rebuilt once** on apex-ui, not moved as PrimeVue then converted. |
| D4 | Email templates, legal/terms, landlord users/roles | **In the package.** They are the same for every app. |
| D5 | Name | **`apex-landlord`**: Composer `exorgroup/apex-landlord`, namespace **`Apex\Landlord\`** (house convention: `Apex\Till\`, `Apex\Autentica\`). **No npm package** (see D11). |
| D6 | Repo | **New private repo** [`exorgroup/apex-landlord`](https://github.com/exorgroup/apex-landlord), local at `C:\WorkFolder\APEX Packages\apex-landlord` alongside the other apex packages. |
| D7 | Versions | **Laravel 12, PHP 8.2+** in every consumer. No Laravel 11 support. |
| D8 | Rollout order | **Greenfield app first, Pando last.** A fresh install is the real acceptance test; Pando carries the live-Stripe and migration-history risk, so it switches only once the package is proven. |
| D9 | Migrations | **Keep Pando's original migration files and filenames.** No squash, since Pando's prod `migrations` table already records them. |
| D10 | Generic components | Anything generic (tables, dialogs, controls) goes into **apex-ui**, never into apex-landlord. The package holds SaaS screens and logic only. |
| D11 | How the screens ship | **House pattern (apex-till, apex-autentica-ui):** the Vue screens ship **inside the Composer package** (`resources/js`). The host reaches them with a Vite alias `@apex/landlord` → `vendor/exorgroup/apex-landlord/resources/js`, so PHP and JS stay version-locked. apex-ui is a `suggest`, not a `require` (it's a build-time npm dependency of the host). |
| D12 | Code layout | `src/Core` = domain (models, services, contracts), **no HTTP/routing/Inertia**; `src/Http` = controllers/routes. Enforced by an architecture test. Pest + Testbench. An `apex-landlord-ai.md` agent reference, as in the other packages. |
| D13 | Landlord operators: users, roles, permissions | **apex-autentica** (groups + resource × CRUDPH matrix, MFA, security log) with its **apex-autentica-ui** screens. The package drops Pando's spatie-based landlord Users/Roles screens. Landlord routes are gated by contributing `route → resource` entries to `autentica.routes` (apex-till's `contributeGateMap` pattern). Pando's **tenant-side** spatie is untouched. |
| D14 | VAT | **Revised and confirmed 2026-12-07:** Stripe Tax computes VAT; plans carry **no** VAT (Pando's were dead data). The package drops `VatRate`, the VAT Rates screen and the plan VAT fields. **apex-locale** supplies the home country's name and standard rate for the VAT sales report. |
| D15 | Table prefix | Package tables are **prefixed, configurable**: `landlord.table_prefix` (env `LANDLORD_TABLE_PREFIX`), default **`ll_`**. Pando sets `''` and keeps its existing unprefixed tables, so no data migration. Prefix is decided once, before the first migrate. |
| D16 | Soft deletes | **Not forced by the base model** (unlike apex-till). Entity models (plans, features, resources, coupons, central users/media) `use SoftDeletes`, matching Pando's existing tables. Pending/record tables (pending signups, terms acceptances…) are plain. |
| D17 | L4 customisation (2026-12-07) | Four optional layers, apex-autentica-ui's pattern: (1) **theme** = apex-ui CSS custom properties, overridden by the host; (2) **layout** = a default `LandlordLayout` (ApexSidebarLayout + `landlordNav` + branding), replaceable; (3) **pages** = default thin pages resolved AFTER the host's own (same name wins; page names in `landlord.pages.*`); (4) **Screens** = layout-free components taking the controller's props, wrappable or replaceable. |
| D18 | L4 dev host | A **Workbench** app inside the package (orchestra/workbench): SQLite central + per-tenant files, demo seeder, apex-ui pinned to a GitHub tag as a BUILT package (one Vue), `tokens.css` before `style.css`, the `@apex/landlord` alias. Stripe optional (a fake StripeSync without keys). TBX (`C:\WorkFolder\APEX TBX`) is the reference for how apex-ui screens are built. |
| D19 | L4 validation | **Laravel Precognition** on the write routes: ApexForm validates live against the real Form Requests (server rules stay the single source of truth). |
| D20 | L4 shared JS | `useRecordActions` (Inertia save/delete → apex-ui alert) is **imported from apex-autentica-ui**, not copied: apex-landlord requires apex-autentica-ui. |
| D21 | L4 order + tests | Workbench → layout + nav → **Features** (reference screen, no Stripe) → review → Coupons (first Stripe screen) → the rest. Vitest + Vue Test Utils for Screens; PHP page tests stay. |

### What apex-ui already gives us (checked in the source, not the README)

The landlord needs **nothing new** in apex-ui:

| Need | apex-ui |
|---|---|
| CRUD forms in modals | `ApexForm`: schema-driven; long/tabs/sidebar layouts × page/modal shells; binds an **Inertia/Precognition form directly** and never submits (host owns the verb) |
| Server-paged lists | `ApexDataTable`: sort, filters, global search, column state, `lazy` + `totalRecords` (verify lazy on the first screen; the file header still lists it as "to come") |
| Shell / nav | `ApexSidebarLayout`, `ApexSidebar`, `ApexMenu`, `ApexBreadcrumb` |
| Confirm / feedback | `ApexDialog`, `ApexAlert`, `ApexConfirmPopup`, `ApexToast` |
| Dashboard / sales report | `ApexChart` (+ parts), `ApexMeterGroup`, `ApexCard` |
| Email templates, legal docs | `ApexHTMLEditor` (replaces TinyMCE in the landlord) |
| Permission-aware UI | `useCan` + `menuPermissions` (hide, don't disable). Wire the resolver to spatie permissions shared via Inertia props |
| Tokens | apex-ui `tokens.css` defines all 35 of Pando's `--apex-*` variables (it has 40). No name clash; check values when Pando switches |

---

## Scope: what moves, what stays

### Moves into apex-landlord

**Central models:** `Tenant` (base), `Plan`, `Feature`, `Resource`, `Coupon`,
`PlanAccessCode`, `PendingSignup`, `PendingDowngrade`, `EmailTemplate`, `LegalDocument`,
`TermsAcceptance`, `PlatformSetting`, `PlatformMetric` (generic metrics only), central media
(landlord avatars), impersonation tokens.
**Not carried (replaced by house packages):** `VatRate` + VAT Rates screen → **apex-locale** (D14);
landlord user roles/permissions (spatie) + Users/Roles screens → **apex-autentica / -ui** (D13).

**Tenant-side models:** `EntitlementSnapshot`.

**Services (`app/Support`):** `Entitlements`, `SnapshotService`, `StripeSync`, `CheckoutService`,
`PlanChange`, `PricingCatalog`, `GraduatedPricing`, `ResourceBilling`, `StoragePool`,
`ReconciliationService`, `PlanMigrationService`, `BillingReports`, `TenantProvisioner`,
`LandlordPermissionCatalog`, `MetricsService` (generic part), `OperatorNotifier`, `TemplatedMail`,
`EmailStyles`.

**Jobs / commands:** `SyncTenantSnapshot`, `NotifyOperators`; `SyncStripe` (`billing:sync-stripe`),
`SyncSnapshots`, `ReconcileTenants`, `MetricsSnapshot`.

**Middleware:** `EnsureTenantActive`, `EnsureFeatureEnabled`, plus the terms-acceptance gate.

**Controllers + screens (central):** landlord Auth + password reset, Dashboard, Tenants (index,
show, provision, suspend, impersonate, subscribe/cancel/resume), Plans (+ access codes, Stripe
sync, migrate), Catalog (Features, Resources), Coupons, VAT rates, Subscriptions, Invoices, Sales
report, Email templates, Legal documents, Users, Roles, Signup (+ code signup, checkout
success/cancel), public `/legal/*` pages.

**Controllers + screens (tenant):** Billing page (+ self-serve resource add-ons), impersonation
landing, terms acceptance.

**Other:** the Cashier webhook listener (`WebhookHandled` → snapshot re-sync, now in
`AppServiceProvider`), the stancl `TenancyServiceProvider` wiring, central migrations + the tenant
`entitlement_snapshot` migrations, email-template seeds.

### Stays in Pando (registered into the landlord via extension points)

| Pando piece | How it plugs in |
|---|---|
| Player Releases (`PlayerRelease`, controller, pages) | landlord **nav item** + Pando routes |
| Setting Baselines (signage settings defaults) | landlord **nav item** |
| Marketing site + enquiry/contact | stays on Pando's central routes; reads `PricingCatalog` from the package |
| Signage platform/tenant metrics (display counts etc.) | **metric collector** + **dashboard cards** |
| Tenant detail extras (displays per tenant) | **Tenant detail tabs** |
| Tenant seeding (roles, `SeedTenantMediaFolders`, settings) | **provisioning seed hook** |
| Resource → model map (displays, users, zones, areas, storage) | published **config** (today's `config/entitlements.php`) |
| Tenant `PermissionCatalog`, all signage domain | untouched |

---

## Package shape

```
apex-landlord/
├─ composer.json         exorgroup/apex-landlord  (Apex\Landlord\ → src/); requires apex-autentica,
│                        apex-locale, stancl/tenancy, laravel/cashier, inertia-laravel; suggests apex-ui
├─ config/landlord.php
├─ database/migrations/          central (original Pando filenames; table names via the prefix)
├─ database/migrations/tenant/   entitlement_snapshot (+ later tenant tables)
├─ routes/central.php · routes/tenant.php
├─ src/Core/             domain: Models (prefixing base Model), services, Contracts, Events, Jobs. No HTTP.
├─ src/Http/             controllers, Form Requests, middleware
├─ src/Console/          apex-landlord:install, billing:sync-stripe, …
├─ src/LandlordServiceProvider.php
├─ resources/js/         Pages/Landlord/**, Pages/Tenant/** (Billing, Terms), Layouts/LandlordLayout.vue
├─ resources/views/      mail + public legal Blade (namespace `landlord::`)
├─ tests/                Pest + Testbench (Arch + Feature)
├─ README.md · PLAN.md · CHANGELOG.md · apex-landlord-ai.md
```

### Configuration (`config/landlord.php`, published by `apex-landlord:install`)

- `table_prefix` (D15), `gate_config` + `routes` / `actions` (the apex-autentica gate map, D13).

- `models`: `tenant`, `landlord_user` (host classes extending the package bases; see Pando switch-over).
- `resources` + `storage`: the resource → model map (moved from `config/entitlements.php`).
- `branding`: app name, logo, accent tokens, mail footer.
- `nav`: extra landlord nav items `{label, icon, route, permission, after}`.
- `dashboard.cards`, `tenant.tabs`, `metrics.collectors`: extension registries (class names).
- `provisioning.seeder`: a class implementing `Contracts\SeedsTenant`, run **inside
  `$tenant->run()`**, not via stancl's SeedDatabase job (see the tenant-provisioning-roles fix).

### Events (the host listens; the package never calls app code directly)

`TenantProvisioned`, `TenantSuspended`, `TenantUnsuspended`, `TenantDeleted`, `PlanChanged`,
`SubscriptionChanged`, `SnapshotSynced`, `CheckoutFailed`.

### Frontend resolution

The host adds a Vite alias `@apex/landlord` → `vendor/exorgroup/apex-landlord/resources/js`
(`preserveSymlinks: true`, as for apex-autentica-ui / apex-till). The package exports
`resolveLandlordPage(name, appPages)` from there. The host's `createInertiaApp` resolver checks
**the app's own pages first**, then the package's, so an app can override a single screen without
forking. Package controllers render namespaced page names (`Landlord/Plans/Index`,
`Tenant/Billing/Index`). ApexUI must be registered globally in the host's Vue app.

---

## Phases

### L0 — Repo and skeleton
- [x] U15-1 Repo `exorgroup/apex-landlord` created; cloned to `C:\WorkFolder\APEX Packages\apex-landlord`.
      Seeded with `README.md`, `PLAN.md`, `CHANGELOG.md`, `apex-landlord-ai.md`.
- [x] U15-2 `composer.json` (PHP ^8.2, Laravel ^12, stancl/tenancy ^3.10, cashier ^16.5,
      inertia-laravel ^2, apex-autentica ^0.3, apex-locale ^0.1 via VCS repos; apex-ui suggested).
      Resolves: Laravel 12.75, cashier 16.11, stancl 3.10.1, autentica 0.3.0, locale 0.1.0.
- [x] U15-3 `LandlordServiceProvider` (config merge, gate-map contribution, migrations, views,
      commands) + `apex-landlord:install`; prefixing base `Core\Models\Model`; `SeedsTenant` contract.
- [x] U15-4 Pest + Testbench (Arch + Feature, 9 passing); GitHub Actions on PHP 8.2/8.3 × L12
      (needs repo secret `COMPOSER_GITHUB_TOKEN` for the private apex-* repos). Tag `0.x` until
      Pando switches; `1.0.0` then. **Not yet committed/pushed.**

### L1 — Backend extraction (copied from Pando; Pando untouched until L6)
L1 runs in slices, each green before the next: **1** data layer · **2** pure services (pricing, entitlements, snapshot, storage, templated mail) · **3** Stripe (StripeSync + apex-locale VAT, checkout, resource billing, reconciliation, plan migration, reports) · **4** tenancy (provisioner, stancl wiring, jobs, commands) · **5** Http (middleware, controllers, Form Requests, routes).

- [x] U15-6 **Slice 1, data layer (2026-12-07).** Central models on a prefixing, central-connection base
      `Core\Models\Model`; `Tenant` (stancl + Cashier, `landlord.stripe.product_tag`); tenant-side
      `EntitlementSnapshot`. 19 migrations (18 central + 1 tenant).
      **D9 refined:** each migration keeps the filename of the ORIGINAL Pando *create* migration but creates the
      table's **current** shape directly (Pando never re-runs a recorded filename, so only names must match).
      Pando's alter/rename/data migrations are not carried. Anything that changes Pando's schema from now on
      is a NEW dated migration (it runs on Pando too).
      **Verified on MariaDB:** package migrations with prefix `''` vs Pando's live central + tenant schema → identical
      except (a) VAT columns (D14, intentional), (b) `platform_metrics.active_displays` (→ L2 metric collector),
      (c) see the bug below. Default email templates seeded from `database/data/email_templates.php` via
      `EmailTemplate::seedMissing()` (never overwrites; `{{ app }}` replaces “APEX Pando”).
- [x] U15-6a **FIXED 2026-12-07.** Pando: migration `2026_12_07_120000_fix_implicit_on_update_timestamps` (explicit `useCurrent()`, no ON UPDATE, on all 4 columns; `accepted_at` restored from `created_at`) + `TermsAcceptance` immutability guard; verified locally — **deploy it to prod** (it repairs prod data on migrate). Package: the same explicit defaults + guard, an Arch test that fails any bare `timestamp NOT NULL` column, and a MariaDB run with `explicit_defaults_for_timestamp = 0` forced → 0 ON UPDATE columns. Original finding: in Pando's DB the first `timestamp NOT NULL`
      column of `terms_acceptances`, `plan_access_codes`, `pending_downgrades` (and the impersonation tokens) carries an
      implicit MariaDB `DEFAULT current_timestamp() ON UPDATE current_timestamp()`. So `terms_acceptances.accepted_at`
      is **overwritten when the row is back-linked to the tenant** at provisioning (local data confirms: accepted_at =
      updated_at, +2h server TZ). That is the legal Terms-acceptance evidence. Also `plan_access_codes.expires_at` and
      `pending_downgrades.effective_at` reset on any update. Check prod; fix = `ALTER … MODIFY … timestamp NOT NULL`
      without the ON UPDATE, and restore `accepted_at` from `created_at` where possible.
- [x] U15-5a **Slice 2, core services (2026-12-07).** `Core\Billing\{GraduatedPricing, PricingCatalog, PlanChange}`,
      `Core\Entitlements\{Entitlements, SnapshotService, StoragePool}`, `Core\Mail\{TemplatedMail, TemplatedMailable, EmailStyles}`
      + `landlord::emails.shell`. Seams introduced:
      - `Contracts\ExtendsSnapshot` (config `landlord.snapshot.extensions`): host data in the snapshot's new `extras` JSON
        column (new dated tenant migration `2026_12_07_130000_add_extras_to_entitlement_snapshot`, runs on Pando too).
        Replaces Pando's hard-wired settings baseline + clamp. **L6:** Pando ships a `SettingsBaselineExtension` and
        its readers move from `setting_baseline` to `extras['setting_baseline']`; the old column is then dropped.
      - `Contracts\OperatorDirectory` (default `ConfiguredOperators` ← `landlord.operators.emails`): who gets operator
        alerts. Replaces spatie `User::role(Super Admin)`; an autentica-backed directory comes with U15-13a.
      - Config instead of hard-coding: `landlord.resources` / `landlord.storage` (was `config/entitlements.php`),
        `landlord.currency.symbol` (was `€`), `landlord.branding.{name, company, logo_url}` (was “APEX Pando”, EXOR,
        apexpando.com logo), `{{ app }}` token in every email.
      24 tests green.
- [x] U15-5b **Slice 3, Stripe & billing (2026-12-07).** `Core\Billing\{StripeSync, CheckoutService, ResourceBilling,
      PlanMigrationService, BillingReports}`, `Core\Entitlements\ReconciliationService`. 31 tests green.
      - **Stripe price signatures unchanged** (`flat|…|exclusive|eur`): Pando's next `billing:sync-stripe` recreates nothing.
      - Product tag, currency, tax code from config (`landlord.stripe.*`, `landlord.currency.code`); plan-change notice
        from `landlord.plans.*` (was `services.apex.*`).
      - `ResourceBilling::apply()` takes the Checkout return URLs as a closure from the Http layer (Core knows no routes).
      - **VAT finding:** Pando's `vat_rates` (+ plan/resource VAT fields, + `syncVatRates()` → Stripe Tax Rates) are dead:
        Stripe Tax computes VAT (`Cashier::calculateTaxes()`, `automatic_tax`), `priceTaxRates()` returns `[]`, no report
        reads them. The package drops them. VAT lives in the **sales report** (Malta VAT-return classification): home country +
        return boxes from `landlord.vat`, country name + standard rate from **apex-locale** (`VatResolver`). See D14 (revised).
      - **Bug fixed in the package (still live in Pando):** `PlanMigrationService` read `pivot->base` / `before[…]['base']`, which
        the graduated-pricing overhaul removed (always 0). Migrated tenants' pending limits ignored the new plan's free band,
        and **unlimited resources became 0 (“not offered”)** at the switch. Now `max(new free band, held)`, null kept.
        **Also fixed in Pando** (same loop, `app/Support/PlanMigrationService.php`, 2026-12-07): deploy it.
- [x] U15-5c **Slice 4, tenancy & operations (2026-12-07).** 37 tests green, incl. **real database-per-tenant** provisioning
      (SQLite file per tenant: migrated, snapshot + owner in the TENANT db, nothing in central, password hashed once,
      rollback drops the db). MariaDB: 21 migrations, 0 ON UPDATE columns.
      - `Tenancy\TenancyWiring` (config `landlord.tenancy.wire`): the package owns the stancl event map. TenantCreated →
        CreateDatabase → MigrateDatabase → SyncTenantSnapshot → `landlord.provisioning.jobs` (pipeline built when the event
        fires, so late config is honoured); TenantDeleted → DeleteDatabase; bootstrap/revert; middleware priority. **No
        stancl SeedDatabase.** The package appends its tenant migrations to `tenancy.migration_parameters`, and sets
        `tenancy.tenant_model` to `Core\Models\Tenant` unless the host set its own.
      - `Core\Tenancy\TenantProvisioner` + `Contracts\SeedsTenant::{seed(), setUpOwner()}` inside `$tenant->run()`;
        owner = `auth.providers.users.model`, already-hashed password written by query builder (no double hash).
      - `Core\Jobs\{SyncTenantSnapshot, NotifyOperators}` (OperatorDirectory), `Core\Operators\OperatorNotifier`.
      - `Core\Metrics\MetricsService` + `Contracts\CollectsMetrics` (`landlord.metrics.collectors`) → new
        `platform_metrics.extras` (new dated migration). Dates compared as Carbon (MySQL DATE and SQLite both match).
      - Commands: `billing:sync-stripe` (no VAT step), `tenants:snapshot`, `tenants:reconcile`, `metrics:snapshot`, new
        `billing:apply-downgrades` (was a closure). Schedule registered by the package (`landlord.schedule`).
      - **apex-locale LC2/001** (its repo): `loc_countries.eu_member` + `Country::isEuMember()/euMembers()`, 122 tests green;
        BillingReports uses it. apex-landlord now requires apex-locale `^0.2` → **commit, push and tag apex-locale v0.2.0**.
      - **L6 notes for Pando:** delete its `TenancyServiceProvider` event map (keep only the spatie cache-reset listeners,
        via Event::listen); RoleSeeder + Super Admin + first/last name → a `SeedsTenant`; `SeedTenantMediaFolders` →
        `landlord.provisioning.jobs`; display count → a `CollectsMetrics`; remove the 3 schedule entries the package now
        owns from `routes/console.php` (keep `tenant:metrics-snapshot`); `config/entitlements.php` → `landlord.resources/storage`.
- [x] U15-5d **Slice 5a, operator access (2026-12-07).** 43 tests green (3 random orders).
      - `Core\Operators\LandlordResources`: `mod_landlord` + 11 `landlord_*` resources (registered by a central migration),
        custom actions suspend/impersonate/bill on tenants; protected group **Landlord Administrators** (merged into
        `autentica.permissions.protected_groups`).
      - `landlord.gate` (`EnsureLandlordPermission`): route → resource (longest prefix, `landlord.routes`) → action
        (`landlord.actions`, else HTTP verb) → `hasPermission()`. **Fails closed** on an unmapped route. Default map keeps
        Pando's route names (`landlord.tenants.*`, `landlord.plans.*`, …).
      - `apex-landlord:operator {email}`: create/promote the first operator; re-syncs the admin group.
      - Tenant middleware: `landlord.feature:<key>`, `landlord.tenant-active` (namespaced: no clash with Pando's).
      - Test hygiene: the install test now removes the config it publishes (a stale copy in Testbench's skeleton had
        been overriding package defaults).
- [x] U15-5e **Slice 5b, HTTP (2026-12-07). L1 COMPLETE.** 52 tests green (2 random orders), incl. real-tenancy HTTP:
      operator impersonates a tenant owner → lands signed in on the tenant subdomain; tenant Billing page renders.
      - Controllers: landlord Auth, PasswordReset, Dashboard, Tenants, Plans (+ access codes, Stripe sync, migrate), Features,
        Resources, Coupons, Subscriptions, Invoices, Sales report, Email templates, Legal documents, Signup, Operators; public
        Legal; tenant Billing. 14 Form Requests. Pando's route names, paths and Inertia page names kept.
      - `routes/central.php` (console + operator auth + signup on the primary central domain; legal pages on every one;
        `landlord.gate` on all console routes) and `routes/tenant.php` (impersonation landing + Billing on subdomains).
        Switchable: `landlord.http.{central,tenant}`. Guests on a central domain → `landlord.login` (`landlord.redirect_guests`).
      - Not ported (as agreed): Roles (apex-autentica-ui), VAT rates (D14), Player releases / Setting baselines / Marketing
        (Pando), operator avatars (Pando media library).
      - **Operators rewritten for apex-autentica** (`UserController`): name/email/groups; blocking = autentica suspension;
        only an administrator may grant or act on Landlord Administrators; autentica guards the last administrator.
      - Seams: `landlord.dashboard.{stats,usage_resource,feature_icons}` (DashboardService → Core\Metrics); per-resource
        counts on the tenant page; `Http\BillingAccess` (isSuperAdmin() if the user model has it, else autentica `update`
        on `landlord.billing.resource`); `Http\Strings::t()` + `landlord.strings.resolver`; `landlord.legal.view` (default
        `landlord::legal.show`); `landlord.impersonation.redirect`; `landlord.tenant_middleware`. The package enables
        stancl's UserImpersonation feature.
      - Form Request rules use MODEL classes (`Rule::unique(Coupon::class, …)`) so the table prefix and central connection apply.
      - Bugs caught: `DB::connection('central')` hard-coded in legal publishing (now stancl's central connection); a moved
        controller missing its base-class import; Windows could not delete tenant SQLite files still open.
      - Added: `throttle:10,1` on the operator login POST (Pando had none).
      - **L6 Pando additions:** operators move spatie → autentica (first/last name, phone, avatar fields dropped: decide
        whether Pando needs them), `landlord.strings.resolver` = a UiStrings adapter, `landlord.legal.view` = `site.legal`,
        `landlord.tenant_middleware` = ['active'], dashboard config (`stats` active_displays, `usage_resource` displays,
        `feature_icons`), Pando's Billing keeps working through `isSuperAdmin()`.
- [x] **L2 COMPLETE** (2026-12-07), 62 tests. **L3 COMPLETE** (U15-14 + U15-15). **Next: L4** (screens on apex-ui).
- [ ] U15-7 Controllers + Form Requests + `routes/central.php` / `routes/tenant.php` (same route
      names and permission names as Pando today).
- [ ] U15-8 Stripe webhook listener, email-template seeds, landlord permission catalogue + role seed.
- [ ] U15-9 Testbench feature tests: provision tenant → subscribe (Stripe test mode) → snapshot →
      quota hard-cap → suspend → impersonate.

### L2 — Seams
- [x] U15-10 Config, model overrides, resource map, branding (2026-12-07). `Core\Models\Tenant::model()` (= `tenancy.tenant_model`
      when it is a landlord Tenant subclass) is what all package code queries; `Cashier::useCustomerModel(Tenant::model())`.
- [x] U15-11 Events (2026-12-07): `TenantProvisioned` (after seeding + owner), `TenantSuspended`, `TenantUnsuspended`,
      `SubscriptionChanged` (from OperatorNotifier::changed, the single path every change takes), `SnapshotSynced`,
      `CheckoutFailed` (U15-14). No package `TenantDeleted`: listen to stancl's.
- [x] U15-12 `SeedsTenant::{seed(), setUpOwner()}` inside `$tenant->run()` (slice 4).
- [x] U15-13 Registries (2026-12-07): nav (`landlord.nav.{sections,items,extra}` → `Http\Navigation`, filtered by route +
      `read` permission, shared as `landlordNav` by `landlord.share` on the console); tenant tabs (`Contracts\ProvidesTenantTab`,
      `landlord.tenant.tabs`, each isolated); dashboard cards (`landlord.dashboard.stats`); metric collectors (slice 4).
- [x] U15-13a **apex-autentica on the central DB: SOLVED without changing autentica (2026-12-07).**
      (1) The landlord loads autentica's Core migrations into CENTRAL itself (`landlord.operators.autentica_migrations`;
      autentica publishes to ONE path, the tenant folder when stancl is present; Laravel dedups by filename).
      (2) autentica caches under `{prefix}.User.{id}`, read from config on every call: TenancyWiring sets prefix+tag to
      `autentica_permissions.central` / `.t.{tenant}` on every context switch, so central and tenant user #1 never share
      an entry on a file/redis cache. (3) **L6 Pando:** autentica appends `EnsureAccountActive` to EVERY `web` request
      (tenant ones too) and Pando's tenant DBs have no `au10_` tables → set `autentica.auth.suspension.enforce=false` or
      migrate them into the tenants. Original note: Autentica detects stancl and treats its tables
      as *tenant* migrations. The landlord needs it on the **central** DB for operators (and the
      other apps may also use it per tenant). Work out how both coexist: central + tenant publish
      paths, `AUTENTICA_TENANCY_ENABLED`, guards. May need a change **in apex-autentica**.
- [x] U15-13b VAT (D14 revised): plans carry no VAT; apex-locale feeds the sales report (slice 3).

### L3 — Hardening (in the package; reaches Pando at L6)
- [x] U15-14 **DONE 2026-12-07 (package only).** FOUR silent paths, not three: (A) a paid plan with nothing to charge
      in the cycle, (B) no Stripe price in this mode (the go-live bug), (C) `createSession()` throws, (D) PAID but the
      return could not confirm/record it (`not_confirmed`, `plan_unresolved`, `finalize_error`). Each now fires
      `Core\Events\CheckoutFailed`; the package listener `AlertOnCheckoutFailed` logs an error and emails the operators
      the new `operator_checkout_failed` template (reason + what to do, e.g. “run billing:sync-stripe in THIS Stripe
      mode”; seeded by a new dated migration). For A–C the customer lands on Billing (`?checkout=failed`) with a
      notice (`checkoutNotice` prop + this response's flash). Paid plans still provision on Free first (never paid
      entitlements without payment). 58 tests green. **Also patched in Pando** (same day, awaiting deploy; see update15).
      Was: (no charge configured, missing price ID,
      `createSession()` throws): user-facing message + `CheckoutFailed` event + operator alert.
- [x] U15-15 **DONE 2026-12-07: update13 Part A built in the package.** L3 COMPLETE. 69 tests.
      - `Core\Licence\LicenceState` (the one rule: active / grace / lapsed, derived from `payment_failed_at` + cycle; grace
        `landlord.licence.grace_days` 2 monthly / 5 annual) → snapshot `licence_state` + `licence_valid_until` (paying: paid-through
        + grace, so a paying customer offline never pauses; grace/lapsed: end of grace; free/comped: null). No Stripe call in
        build(): `paid_through` is recorded from each `invoice.paid`. `Entitlements::licence()` + in `forInertia()`.
      - `Core\Licence\HandleStripeWebhook` (Cashier WebhookHandled): `customer.subscription.*` re-sync (moved from Pando's
        AppServiceProvider), `invoice.payment_failed` → grace (first attempt only), `invoice.paid` → paid-through, clear grace,
        lift ONLY an automatic Billing suspension (`suspended_by = system`).
      - `billing:enforce-grace` (hourly, scheduled): lapse → automatic Billing suspension (so `landlord.tenant-active` sends the
        tenant to Billing); one reminder ~24h before.
      - Events `LicencePaymentFailed`, `LicenceLapsed`, `LicenceRestored`. Four editable templates. Recipients: tenant side =
        `Contracts\BillingContacts` (default billing email); landlord side = tenant `billing_report_email` → platform setting
        `licence_report_email` → `landlord.licence.report_email` → operators. Console: licence on tenant list/page, PUT
        `tenants/{tenant}/report-email`.
      - **Stays with the host (Pando):** A-6 players (pause on `licence_valid_until`, offline; `LicenceLapsed` → pause now) and
        the A-7 grace banner (from `Entitlements::licence()`). **L6 Pando:** delete its own WebhookHandled listener; bind a
        `BillingContacts` adding its tenant Super Admins; the LIVE Stripe webhook must subscribe to `invoice.payment_failed` +
        `invoice.paid`.
      Was: **Recommended: in the
      package** (generic licence state + events). Pando's "display paused" player behaviour
      becomes a listener on those events.

### L4 — UI on apex-ui
- [x] **L4 started (2026-12-07): workbench + layout + the Features REFERENCE screen, awaiting review (D21).**
      Workbench (`testbench.yaml`, `workbench/`): SQLite central + per-tenant files, demo seeder through the real provisioner,
      offline StripeSync without keys, host-style Inertia sharing (`auth` + PermissionMap, flash). JS: `resources/js/`
      (`index.js`, `plugin.js` LandlordPlugin + alert interpreter + replaceable layout, `pages.js` host-first resolution,
      `Layouts/LandlordLayout.vue` ApexSidebarLayout + ApexMenu from `landlordNav`, `Components/PageHeader.vue`,
      `Screens/Catalog/FeaturesScreen.vue`, `Pages/Landlord/Catalog/Features.vue`). All page names via `landlord.pages.*`;
      Features Form Requests expose `clientRules()` (+ Precognition on store/update). Verified: PHP 70 tests, Vitest 5,
      production build, the workbench serves sign-in → Features with props/nav/permissions.
- [x] **Features approved (2026-12-07); Coupons built** (first Stripe screen): `Screens/Billing/CouponsScreen.vue` + page; `clientRules()` in the FORM's units (euros, any case; the server converts); Precognition on store/update; shared `styles/screens.css` (apex-ui tokens only) loaded by LandlordPlugin; the layout's flash pop-up stays quiet while an action's alert is open. Sign-in + operator password pages (GuestLayout) and the "Not built yet" placeholder. `tools/browser-smoke.cjs` (real Chromium: sign in, Features, create a coupon). PHP 71, Vitest 8.
- [x] (2026-12-07) Alert font fixed in **apex-ui** (uncommitted: `.apex-alert-overlay` sets `--font-sans`, spec + changelog) with a
      one-line landlord workaround until that release; overlay motion `landlordOverlayTransition` (in from the top to the centre,
      out from the centre downwards; measured in Chromium). Shared composables `useServerTable` + `useRecordDialog` (Features
      and Coupons moved onto them); **Resources** built. Screens done: Features, Coupons, Resources, Sign in, password reset.
      Next: Email templates, Legal, Subscriptions, Invoices, Sales report, Operators, then Plans, Tenants, Dashboard, Signup, Billing.
- [x] (2026-12-07) apex-ui alert font committed + pushed (adba2f6, untagged: the landlord stays on `#v0.5.0` with its workaround until a tag).
      **Email templates** (edit-only modal, ApexHTMLEditor body, the placeholder list beside it), **Legal documents** (fixed list +
      full-page editor; a document never published opens as v1.0 and publishes on save — it used to 404), **Subscriptions**
      (read-only, row → tenant), **Invoices** (Stripe, client-side search/sort, PDF + Stripe links), **Sales report** (period,
      totals, VAT-treatment groups with return boxes, OSS by country, documents, CSV export). Shared `useMoney` (the
      `landlordCurrency` prop, now shared) and `useEditorCss` (the HTML editor is an iframe: host font/colours copied in).
      Precognition on the legal + template saves. Smoke check covers every screen + a template save + publishing a document.
      PHP 73, Vitest 14. Next: Operators, then Plans, Tenants (+ Show), Dashboard, Signup, Billing.
- [x] (2026-12-07) **Operators** (list, create/edit modal with groups, set-password email, block/unblock, delete; you cannot
      block/delete yourself, a non-administrator only views administrators) + **Groups & permissions** = apex-autentica-ui's
      RolesScreen adopted into the console (D13): while the host keeps autentica-ui's defaults, its routes run behind
      `landlord.gate` + `landlord.share` and render `Landlord/Groups/Index`; `admin.roles` → resource `groups`, registered under
      mod_landlord if missing and granted to Landlord Administrators. Shared `usePostAction` (confirm → POST → report).
      **Fix:** every operator reset/set-password email (forgot password, new operator, re-send) crashed on `password.reset`
      (not a landlord route): `OperatorPasswordLink` sends the branded `password_reset` template linking to
      `landlord.password.reset` (as Pando's User model does); host emails untouched. The old test faked the notification so never
      built the link; it now checks the sent email's link. PHP 75, Vitest 17.
- [x] (2026-12-07) Both fixed UPSTREAM (uncommitted): **apex-autentica** — saving the matrix silently REVOKED every custom
      permission (setMatrix rewrote rows from the six letters); now kept unless given, `setMatrix(…, $customs)`,
      `customsFor()`, `autentica.permissions.custom.actions` (resource => [action => label]); GroupMatrixTest.
      **apex-autentica-ui** — the screen lists each resource's custom actions under its name (Read rule applies),
      validates them, a neutral protected-group notice, and the grid fits a ~730px column (All was clipped).
      The landlord contributes its labels (`LandlordResources::customActions()`). Tested via files copied into
      vendor/; **release needs: autentica v0.3.1 + autentica-ui v0.1.3 tagged, landlord constraints bumped.**
- [x] (2026-12-07) **Plans & Packages**: list (price, what it includes in words, tenants, draft/published, popular/custom),
      sidebar modal Details · Pricing · Features · Resources from the catalogue; graduated tiers in `TierEditor` (ApexForm field
      slot; rows read back in words); slug follows the name; Free locks prices; an edit first lists its changes (alert
      `changes`), then the server's migrate-subscribers offer (`landlordMigration`, shared by the package now, not the host);
      Sync to Stripe; custom plans' access codes (`AccessCodesDialog`). Plans have no VAT (D14). Precognition on store/update.
      **apex-ui fixes (uncommitted):** an alert opened during the previous one's exit was invisible (`showing = state.open`,
      alert-reopen.spec) — landlord waits out the exit until it is on that release; and my pushed alert-font.spec used
      `__dirname`, failing the fatal-typecheck gate (now process.cwd()). PHP 77, Vitest 22. Next: Tenants (+ Show).
- [x] (2026-12-07) apex-ui 3e723db, apex-autentica e533e7a, apex-autentica-ui c6e29cd committed + pushed (NOT tagged).
      **Tenants**: list (live usage per catalogue resource, one status: Suspended › Unreachable › Unpaid › Payment due ›
      Active), provision (Precognition: subdomain), suspend (category + emailed reason), reactivate, delete (type the id).
      **Tenant page** (`TenantDetail`): counts, account, database, billing (subscribe/change/cancel/resume), licence
      (+ report email), access, users (sign in as, new tab), Terms acceptances, host tabs (`#tab-<key>` slot), danger zone.
      Dialogs: Provision / Subscribe / Suspend / Delete; `usePostAction` takes a method. **Fixes:** the subscribe plans
      read the dropped pivot `base` (always 0) → included / max from the tiers; live usage read Pando's `entitlements.*`
      keys → `landlord.resources` + `Entitlements::storageBytesUsed()`; `Rule::exists('plans'|'coupons')` ignored the
      table prefix → models, in new Suspend/SubscribeTenantRequest (clientRules). The owner's one-time password was only
      inside the success message (which the report never shows) → its own flash, shared as `landlordOwnerPassword`, shown
      on the tenant page until closed. **Pando has the same `base` bug** in its console subscribe modal (not fixed there).
      apex-ui to report: ApexSelect floats its label only when given a placeholder, yet draws the default one (overlap);
      the landlord passes placeholders. PHP 79, Vitest 27. Next: Dashboard, Signup, tenant Billing.
- [x] (2026-12-07) **Released**: apex-ui v0.5.1 (ApexSelect/Multiselect/CascadeSelect/TreeSelect floating label vs default
      "Select…" fixed + the alert font + the alert reopen), apex-autentica v0.3.1, apex-autentica-ui v0.1.3 (requires
      ^0.3.1). The landlord requires them (composer ^0.3.1 / ^0.1.3, npm #v0.5.1); its two workarounds are gone (alert-font
      CSS, the wait before the migration offer). Pando: its console subscribe modal fixed too (uncommitted).
      **Dashboard** (`DashboardScreen`): headline cards with sparklines and period deltas, MRR trend, plans donut + legend
      (one palette: `--ll-plan-1…8` handed to the chart), newest tenants with headline usage / cap, feature reach,
      storage-pool gauge. DashboardService payload cleaned: ApexIcon names (no `pi-*`), no CSS colours, `usage` /
      `usage_label` (not Pando's `displays`), no `display_color` (no such column). Workbench seeds 90 days of metrics.
      PHP 80, Vitest 32; smoke: no browser errors. Next: Signup, tenant Billing.
- [x] (2026-12-07) **Signup** (`SignupScreen`, public, guest layout widened by `.ll-wide`): Account · Plan · Configure ·
      Review; graduated prices exactly as Stripe bills (`graduatedPrice`); `?plan=` / `?qty[...]=` preselect; access-code
      private plan; Terms gate (dialog + public page); generic resources (Pando's hard-coded displays/users gone). Not
      precognitive (the store route's throttle would be spent by live checks): server errors take the visitor to their step.
      `legal` paths + `rules` sent. **Sent** page. Verified end to end: submit → email link → workspace → owner signed in.
      **Tenant Billing** (`TenantBillingScreen`, `tenantLayout` from the host): plan + named limits (storage with its unit),
      billing details (UpdateBillingDetailsRequest, countries from apex-locale), Manage resources with a live cost preview
      and confirm (checkout when unsubscribed), invoices, suspended notice. Texts through `landlordT` with Pando's
      `billing.index.*` keys. **Fix:** saving billing details called Stripe unguarded → a server error on any Stripe
      failure; now reported + a message (Pando has the same unguarded call). Workbench: tenant `/dashboard` → Billing,
      owner manages billing, offline Stripe gives placeholder price ids. PHP 83, Vitest 38; smoke clean.
      **L4 screens COMPLETE.** Left for L4: U15-20 sweep (every screen's rules vs its Form Request), then L5 (app #1).
- [x] (2026-12-07) Signup: the Privacy Policy, Acceptable Use and DPA open in the page's dialog like the Terms (`documents`
      prop; `LegalDocument::LABELS`), the plan choices leave out the chosen plan. **Pando got the same** (signup dialog +
      picker, and the billing-details Stripe guard + `billing.flash.details_failed` in its catalogue), uncommitted.
- [x] (2026-12-07) **U15-20 sweep**: every Form Request a screen uses has `clientRules()` sent to its page;
      `ClientRulesTest` now fails if a browser rule is not also a server rule for that field (coupon equivalences listed
      with reasons: form units, conditional fields, Rule::in). Server-required fields the browser cannot check are covered
      by their control or the flow; gap fixed: a coupon's expiry picker offers no past date (`after:today`); signup promo
      code capped at 64. `usePostAction` now says the server's validation message instead of a bare "Not saved".
      PHP 85, Vitest 38; smoke clean. **L4 COMPLETE.** Next: L5 — install into greenfield app #1 (U15-21).
      Next: Plans, Tenants (+ Show), Dashboard, Signup, Billing.
- [ ] U15-16 `LandlordLayout` on `ApexSidebarLayout`; `useCan` resolver from shared permissions;
      nav registry rendered through `menuPermissions`.
- [ ] U15-17 `resolveLandlordPage()` + host install notes.
- [ ] U15-18 Screens, each **ApexDataTable (lazy) + ApexForm modal**: Tenants (+ Show), Plans
      (+ access codes), Features, Resources, Coupons, Subscriptions, Invoices, Sales report, Email
      templates, Legal, Dashboard, Auth/password reset. Operators/groups/permissions come from
      **apex-autentica-ui** (D13); VAT bands from **apex-locale** (D14).
- [ ] U15-19 Public: Signup flow, `/legal/*`. Tenant: Billing, Terms acceptance, impersonation landing.
- [ ] U15-20 Validation: Form Requests stay the source of truth; ApexForm mirrors them
      (precognition adapter where it helps). Reuse Pando's existing rules; anything new means
      **stop and ask** (CLAUDE.md §6.5).

### L5 — Greenfield consumers
- [~] (2026-12-07) **App #1 = a blank Laravel 12 app** (`C:\WorkFolder\APEX Landlord App1`, MariaDB, port 8002; local git,
      no remote), installed from v0.1.0 then pointed at this folder (path repo) to fix as we go. Its tenant app is minimal:
      sign-in, a Projects dashboard (the `projects` resource), the package's Billing in its own tenant layout.
      **Passed in a real browser:** central migrate → provision (own DB + scoped MySQL user + owner) → operator adds a
      resource and a plan limit → quota hit refused with the package's message → suspend → tenant sent to Billing with
      the reason → reactivate → "Sign in as" lands signed in. **Stripe steps** (signup with checkout, plan change,
      invoice) are deferred by the user to the first true app (U15-23), not App1.
      **Findings, fixed in the package (U15-22):** (1) README status stale; (2) install command listed 2 of ~10 steps →
      lists them all; (3) tightenco/ziggy only in require-dev → documented as a host step; (5) the console sat on
      stancl's first central domain, 127.0.0.1, which cannot have subdomains → `LANDLORD_CENTRAL_DOMAINS`; (6) tenant
      DBs got no scoped MySQL user → permission-controlled manager by default (`scoped_database_users`); while fixing
      these, setting stancl keys in register() wiped stancl's `tenancy.database` block (one-level merge) → applied in
      boot(); (7) a published config hides keys added inside existing blocks → upgrade note; (9) no tenant-app docs →
      README "Setting up a host" (tenant migrations, `login`/`logout` names, landlord.tenant-active, landlord.resources,
      denyForResource, tenantLayout); (10) stancl's per-tenant asset() URLs 500'd Vite's assets (blank tenant pages) →
      off by default; (11) apex-autentica checks suspensions in the TENANT database on every sign-in → its Core tenant
      migrations are now contributed to every tenant (the Tenancy tests no longer add them by hand).
      (4) FIXED in the package: `laravel-precognition-vue-inertia` is deprecated on npm; Inertia's own useForm has the
      same Precognition API since 2.3, so the 8 screens import it from `@inertiajs/vue3` (^2.3) and the old package is
      gone from devDependencies. apex-autentica-ui v0.1.4 released with the same change (RolesScreen); the landlord requires
      ^0.1.4, so hosts need no old package;
      (8) FIXED: apex-locale v0.2.0 tagged; the landlord requires `^0.2` (no dev-main), App1 installs it plainly; the stray `acme` tenant row in App1 removed (user's OK).
- [ ] U15-21 App #1: `composer require` + `npm install` + `apex-landlord:install`. Acceptance:
      central migrate → provision tenant (DB + scoped MySQL user + seeds) → signup with checkout
      (test mode) → quota hit → plan change → suspend → impersonate → invoice visible.
- [ ] U15-22 Fix whatever App #1 exposes (package changes only; no app-side forks).
- [ ] U15-23 App #2 install; extension points proven by a second product.

### L6 — Pando switch-over (last)
- [ ] U15-24 **Freeze** landlord/billing feature work in Pando from L1 start. Fixes go to the
      package and are noted here.
- [ ] U15-25 Keep the **class names stored in data** stable:
      - `App\Models\Tenant` stays as a thin class `extends Exorgroup\ApexLandlord\Models\Tenant`
        (Cashier billable + stancl `tenant_model`).
      - The same for the central `User` (spatie `model_type`).
      - Morph map + `class_alias` shims for anything else found by a DB grep of `App\\`.
- [ ] U15-25a Set `LANDLORD_TABLE_PREFIX=` (empty) so the package uses Pando's existing tables (D15).
- [ ] U15-25b Landlord operators: spatie → apex-autentica (map existing landlord roles to groups,
      keep the users). Pando's `vat_rates` → apex-locale VAT bands (map each plan). Both are data
      migrations on live billing: rehearse on a prod copy.
- [ ] U15-26 Migrations: package files carry the **same filenames** → `migrate` sees them as already
      run. Verify on a prod DB copy with `migrate --pretend` (must be empty).
- [ ] U15-27 Delete the in-app copies, register Pando's extensions (Player Releases, Setting
      Baselines, signage metrics/cards/tabs, seed hook). **Setting Baselines** = two
      `Contracts\ProvidesSettings` tabs (Security, Media) placed before the package's Platform tab in
      `landlord.settings.sections`; their fields/rules from Pando's `UpdateSettingBaselineRequest` and
      `landlordSettings.schema.js`; `save()` writes the baseline and re-syncs snapshots (clamp). The
      storage pool already lives in the package's Platform tab. Operator profiles (0.1.2) already carry
      Pando's first/last name, phone, address, notes and photo: map them from Pando's users columns.
- [ ] U15-28 Deploy: drain queues first (serialized `SyncTenantSnapshot` payloads), then run
      `billing:sync-stripe` **in live mode** (the go-live lesson), then a smoke test with a real
      checkout + refund.
- [ ] U15-29 Pando's tenant Billing page is now apex-ui inside the PrimeVue shell. Accepted until
      Pando's own apex-ui conversion.

---

## Risks

| Risk | Mitigation |
|---|---|
| Class names in DB / queue payloads break after the namespace change | Host keeps thin `App\Models\Tenant`/`User` subclasses; morph map; drain queues (U15-25, U15-28) |
| Migrations re-run on Pando prod | Identical filenames; `migrate --pretend` on a prod copy (U15-26) |
| Pando and package drift during extraction | Landlord freeze in Pando (U15-24) |
| Live billing regression in Pando | Pando goes last; package proven on two greenfield apps in Stripe test mode first |
| Over-generalising for imagined apps | Generalise only what App #1/#2 actually need (KISS) |
| apex-ui `lazy` table mode incomplete | Verify on the first screen; fix **in apex-ui** if needed (D10) |

---

## In the new repo

`README.md` (install + host wiring), `PLAN.md` (decisions D1–D16 and the phase checklist, kept in
step with this doc), `CHANGELOG.md`, `apex-landlord-ai.md` (agent reference). **This doc stays the
origin/history**; `PLAN.md` is where progress is ticked once work moves into the package.
