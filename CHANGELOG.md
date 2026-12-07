# Changelog

## Unreleased

## [0.1.3] — 2026-12-08

### Fixed
- Upgrading with an older published `config/landlord.php` no longer hides new screens. Laravel
  merges package config one level deep, so 0.1.2's Settings page was missing from App1's copy:
  no route-permission mapping (the gate refused the page) and no menu item. The package now
  completes the host's copy at boot, the host winning: `routes`, `actions` and `pages` gain the
  package's missing keys, `nav.items` the package's missing items (by `key`), and every other
  block its missing single values. New `nav.hide` (item keys not to show) replaces deleting an
  item from `items`, which the completion would otherwise add back.

## [0.1.2] — 2026-12-08

Requires apex-ui v0.5.2 and apex-autentica-ui ^0.1.5. **Run `php artisan migrate`** (operator profiles, the Settings resource).

### Changed
- The tenant page takes the console record-page look (as APEX Pando): each card has a header with the
  title (and its status), a one-line description and its actions on the right; label/value rows with
  rules between them; the counts as large figures; Billing, Licence, Access, then a Danger zone.
- The coupon dialog takes the console record-dialog look (as APEX Pando): an eyebrow ("Coupon") and icon
  header, a sidebar of two sections (Discount; Restrictions), a Discount select, "Create" for a new one.
  Active / inactive stays the list's toggle. The eyebrow needs apex-ui 0.5.2 (ignored by older ones).
- Fields whose server rules say `required` show the required mark (useRecordDialog).
- Features: Unit is offered for every type, not only numbers (an on/off feature can count something,
  e.g. "Display"), and has its own column in the list. The dialog takes the same eyebrow/icon header,
  Label and Key side by side, "Sort order".
- Operators get APEX Pando's user dialog: eyebrow/icon header, a sidebar of Profile (photo with
  initials, upload with a square crop, remove; first name and surname; email; groups), Contact &
  address (telephone, street, city, country) and Notes (internal notes), and "Send password reset"
  in the footer. The list shows each operator's photo or initials.
- The legal document editor and the email template dialog get a formatting toolbar (`HtmlField`):
  paragraph/headings, bold, italic, underline, strike, link, highlight, image, table, lists, quote,
  alignment, undo/redo and the source view. apex-ui's HTML editor draws none by itself. The legal
  editor marks its required fields.
- Every dialog has the record-dialog look of the coupon one: a caption and a blue icon tile over a
  Title Case title (plans, resources, email templates, new tenant, subscribe, suspend, delete tenant,
  access codes, the signup legal reader, the photo crop, and Groups & permissions through
  apex-autentica-ui's new `dialog_head`). Required marks on the tenant dialogs too
  (`composables/requiredMarks.js`, shared by every form). Needs apex-ui 0.5.2 and
  apex-autentica-ui 0.1.5.

### Added
- **Settings** page (System → Settings, resource `landlord_settings`): one tab per
  `landlord.settings.sections` class (`Contracts\ProvidesSettings`). The package's **Platform** tab
  sets the sellable storage pool (`storage_pool_mb`, which StoragePool already enforced but nothing
  could set) and the licence report email (`licence_report_email`). A host adds its own tabs (Pando:
  the tenant Security and Media baseline). **Run `php artisan migrate`** (registers the resource and
  grants it to Landlord Administrators).
- `operator_profiles` (central, prefixed) holds the profile, so the host's users table needs nothing
  beyond name and email; `users.name` is kept as "First Surname". **Run `php artisan migrate`.**
- Operator photos: `landlord.operators.avatar_disk` (default `local`, private) and
  `avatar_directory`; served by `landlord.users.avatar` behind the operators permission. Up to 4 MB,
  jpg/png/webp; a replaced or removed photo's file is deleted.
- Store/UpdateUserRequest take `first_name`, `last_name` (required), `phone`, `address`, `city`,
  `country`, `comments`, `avatar`, `avatar_removed` instead of `name` (APEX Pando's rules).

## [0.1.1] — 2026-12-07

Fixes found installing into a blank Laravel 12 app (L5).

### Fixed
- Tenants could not sign in: apex-autentica checks suspensions in the current (tenant) database on
  every sign-in. Its Core tenant migrations are now added to every tenant's migrations.
- Blank tenant pages: stancl's per-tenant `asset()` URLs broke Vite's built assets. Off by default
  (`landlord.tenancy.tenant_asset_urls`).
- The console sat on stancl's first central domain, 127.0.0.1, which cannot have subdomains:
  `LANDLORD_CENTRAL_DOMAINS` (`landlord.tenancy.central_domains`) sets them.
- Tenant databases got no scoped MySQL user: stancl's permission-controlled manager is the default
  (`landlord.tenancy.scoped_database_users`). These tenancy settings are applied in `boot()`, after
  every package has merged its config.

### Changed
- Live validation uses Inertia's own `useForm` (`@inertiajs/vue3` ^2.3); the deprecated
  `laravel-precognition-vue-inertia` is no longer needed.
- Requires apex-locale ^0.2 (no `dev-main`) and apex-autentica-ui ^0.1.4.
- `apex-landlord:install` lists every remaining host step; the README has a complete "Setting up a
  host" guide (tenant app included) and an upgrade note on the published config.

## [0.1.0] — 2026-12-07
- L0 skeleton: `LandlordServiceProvider` (config merge, apex-autentica gate-map contribution,
  migrations, views), `apex-landlord:install`, prefixing base model (`landlord.table_prefix`,
  default `ll_`), `SeedsTenant` contract, Pest + Testbench with architecture tests, CI.
- L1 slice 1, data layer: central models (plans, features, resources, coupons, access codes, pending
  signups/downgrades, email templates, legal documents, terms acceptances, platform settings/metrics),
  `Tenant` (stancl + Cashier), tenant-side `EntitlementSnapshot`, 19 migrations, default email templates.
- L1 slice 2, core services: graduated pricing, public pricing catalogue, plan-change diff,
  Entitlements (snapshot reads + central re-check), SnapshotService with host `ExtendsSnapshot`
  extensions (`extras` column), StoragePool with an `OperatorDirectory`, branded templated email.
- Fix (U15-6a): explicit defaults on NOT NULL timestamps (no implicit MySQL ON UPDATE); a Terms
  acceptance date is immutable; an architecture test forbids bare NOT NULL timestamp columns.
- L1 slice 3, Stripe & billing: StripeSync (no VAT tax rates; signatures unchanged), CheckoutService,
  ResourceBilling (return URLs from the caller), PlanMigrationService (fixed: graduated free band and
  unlimited resources), ReconciliationService, BillingReports (home-country VAT via apex-locale).
- L1 slice 4, tenancy & operations: stancl event map owned by the package (no SeedDatabase),
  TenantProvisioner with `SeedsTenant::seed()/setUpOwner()`, tenant migrations added to stancl's paths,
  operator notifications via `OperatorDirectory`, MetricsService with `CollectsMetrics` collectors
  (`platform_metrics.extras`), commands + schedule (new `billing:apply-downgrades`). Requires apex-locale ^0.2.
- L1 slice 5a, operator access: apex-autentica on the central database (Core migrations loaded
  centrally, permission cache scoped per tenancy context), landlord resources + protected Landlord
  Administrators group, fail-closed `landlord.gate`, `apex-landlord:operator`, `landlord.feature` /
  `landlord.tenant-active` middleware.
- L1 slice 5b, HTTP: landlord console, operator auth, signup, public legal and tenant Billing
  controllers + Form Requests + routes (Pando's names kept); operators on apex-autentica groups and
  suspension; dashboard/billing/strings/legal/impersonation seams; guest redirect; UserImpersonation
  enabled. L1 (backend extraction) complete.
- L3 / U15-14: a customer who chose to pay is never silently left on Free. `CheckoutFailed` event
  (no_charge, no_price, session_error, not_confirmed, plan_unresolved, finalize_error) → error log +
  `operator_checkout_failed` email; the customer lands on Billing with a notice.
- L2, seams: `Tenant::model()` honours a host tenant subclass everywhere (and Cashier's customer
  model); lifecycle events (TenantProvisioned, TenantSuspended/Unsuspended, SubscriptionChanged,
  SnapshotSynced); console menu registry (`landlord.nav`, shared as `landlordNav`); tenant-page tabs
  (`ProvidesTenantTab`).
- L3 / U15-15, licence enforcement (update13 Part A): LicenceState (active/grace/lapsed) in the
  snapshot with a valid-until date; Stripe webhooks (payment failed → grace, paid → restore);
  `billing:enforce-grace` (hourly: lapse → automatic Billing suspension, one reminder); four
  templates; BillingContacts hook; per-tenant report email with fallbacks. L3 complete.
- L4 (started): workbench app (Orchestra Workbench, demo data, offline Stripe), LandlordPlugin,
  host-first page resolution, default LandlordLayout (apex-ui sidebar + permission-filtered nav),
  the Features reference screen (server-driven table, ApexForm modal, Precognition, kill switch),
  configurable page names (`landlord.pages.*`), Vitest for screens.
- L4: Coupons and Resources screens; shared `useServerTable` / `useRecordDialog` composables and
  `styles/screens.css`; `landlordOverlayTransition` (overlays fly in from the top, leave downwards);
  sign-in / password-reset pages (GuestLayout); "Not built yet" placeholder instead of a blank page.
- L4: Email templates, Legal documents (list + full-page editor), Subscriptions, Invoices and Sales report
  screens; `useMoney` + shared `landlordCurrency`; `useEditorCss` for ApexHTMLEditor. Fix: editing a legal
  document that was never published opened a 404; it now opens as version 1.0 and publishes on save.
- L4: Operators screen; Groups & permissions (apex-autentica-ui) adopted into the console behind `landlord.gate`;
  `usePostAction`. Fix: operator password emails linked to `password.reset` (missing in a landlord app → error);
  they now send the branded `password_reset` template (`OperatorPasswordLink`) → `landlord.password.reset`.
- L4: the permissions screen lists the landlord's custom actions (suspend, sign in as, manage billing), via
  `autentica.permissions.custom.actions`.
- L4: Plans & Packages screen (`PlansScreen`, `TierEditor`, `AccessCodesDialog`); the plan-migration offer is shared
  by the package as `landlordMigration`.
- L4: Tenants list and tenant page (`TenantsScreen`, `TenantDetail`, Provision / Subscribe / Suspend / Delete dialogs).
  Fixes: subscribe offered every resource as 0 included (dropped pivot `base`); live usage read the wrong config keys;
  the subscribe/suspend rules ignored the table prefix; the owner's one-time password is shown on the tenant page.
- L4: Dashboard screen. The dashboard payload uses ApexIcon names, no CSS colours and generic `usage` / `usage_label`
  keys (was `displays`); `landlord.dashboard.stats[].icon` is an ApexIcon name. Requires apex-autentica ^0.3.1,
  apex-autentica-ui ^0.1.3 and apex-ui v0.5.1.
- L4: Signup wizard and tenant Billing screens; `LandlordPlugin` options `tenantLayout` and `t`; `graduatedPrice`.
  Fix: saving billing details when Stripe fails shows a message instead of a server error.
- L4: signup reads every legal document in its dialog (`documents` prop); the plan choices omit the chosen plan.
- U15-20: `ClientRulesTest` guards the browser rules against the Form Requests; coupon expiry has no past dates;
  `usePostAction` reports the server's validation message.
