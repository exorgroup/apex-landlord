# apex-landlord — agent reference

Multi-tenant SaaS layer for Laravel: tenancy, plans/billing, entitlements, landlord console. Read this
before writing code in the package or wiring it into a host. Decisions and phases: [PLAN.md](PLAN.md).

The API here is verified against the source. Do not invent method names; if something is not listed
here, check `src/` before using it.

## Setup facts

- Namespace `Apex\Landlord\`. **`src/Core`** is the domain (models, services, contracts) and holds no
  HTTP, routing or Inertia. **`src/Http`** has controllers and routes. `tests/Arch/ArchitectureTest.php`
  enforces it. `Core\Contracts` holds interfaces only.
- Every model extends `Apex\Landlord\Core\Models\Model`. Its table gets the prefix from
  `config('landlord.table_prefix')` (default `ll_`; `''` = unprefixed, used by Pando). Use
  `Model::prefixed('plans')` in migrations and raw queries, never a hard-coded name.
- Soft deletes are **per model**, not in the base: entity models `use SoftDeletes`; pending/record
  tables (signups, terms acceptances) do not.
- Config lives under `landlord.*` (`config/landlord.php`), merged with `mergeConfigFrom` (one level
  deep). `landlord.routes` / `landlord.actions` are merged **per key** into
  `{landlord.gate_config}.routes|actions` (default `autentica`) in `boot`, the host winning.
- Views namespace: `landlord::`. Publish tag: `landlord-config`. Install: `apex-landlord:install`.
- Tenant seeding is the host's `Core\Contracts\SeedsTenant::seed(Tenant $tenant)`, run inside
  `$tenant->run()`, **never** stancl's SeedDatabase job.
- Tenancy is always stancl multi-database, subdomain-identified. There is no single-DB mode.

## Data layer (L1 slice 1)

- Central models (all on `Core\Models\Model`): `Plan` (features()/resources() via prefixed pivots `plan_feature` / `plan_resource`, accessCodes()), `Feature` (TYPES boolean|number), `Resource`, `Coupon`, `PlanAccessCode` (mint(), isRedeemable(), matchesEmail(), status()), `PendingSignup`, `PendingDowngrade` (scopeDue), `EmailTemplate` (seedMissing()), `LegalDocument` (KEYS, PATHS, current()), `TermsAcceptance`, `PlatformSetting` (get/set), `PlatformMetric`.
- `Tenant` extends stancl's Tenant (+ Cashier Billable); custom columns in `getCustomColumns()`; everything else in `data`.
- `EntitlementSnapshot` is TENANT-side (row id 1), not on the central base; table via `Model::prefixed()`.
- **Migrations:** a file keeps the filename of Pando's original create migration and builds the current shape. NEVER edit a shipped migration to change schema: add a new dated one (Pando runs it too).
- There is no VAT on plans (Stripe Tax computes it; reference rates come from apex-locale) and no `active_displays` metric (L2 collector).

## Services (L1 slice 2)

- `Core\Billing\GraduatedPricing::price(tiers, qty)` (cents) / `included(tiers)` (null = unlimited free) / `cap(tiers)`. A tier is `['up_to' => int|null, 'unit_price' => float]`.
- `Core\Billing\PricingCatalog::plans()` / `compareMatrix()` / `flush()` (cached 10 min). `Core\Billing\PlanChange::capture()` / `diff()` / `affectsPrice()`.
- `Core\Entitlements\Entitlements` (scoped): `has()`, `value()`, `limit()`, `used()`, `remaining()`, `allowsAnother()`; write-time `denyForResource()` / `denyForStorage()` re-check CENTRAL. Tenant context only.
- `Core\Entitlements\SnapshotService::build(Tenant)` (central) / `sync(Tenant, force)` (writes inside `$tenant->run()`) / `stagePending()` / `syncAll()`. Host data via `Contracts\ExtendsSnapshot` → snapshot `extras`.
- `Core\Entitlements\StoragePool`: `denyForSale(mb, excludeTenant)`, `checkAndAlert()` (85%, once). Recipients: `Contracts\OperatorDirectory` (default `landlord.operators.emails`).
- `Core\Mail\TemplatedMail::send(key, to, vars, name, rawVars, ctaUrl, facts)`: `{{ app }}` always available; vars escaped, rawVars verbatim; never throws (logs).

## Billing (L1 slice 3)

- `Core\Billing\StripeSync`: `syncPlans()` / `syncPlan()` / `syncCoupon()` / `setCouponActive()` / `couponUsage()` / `couponRedeemable()`. Prices are immutable: reused while their metadata `sig` matches. **Never change the sig format** (every live price would be recreated). There is NO `syncVatRates()`: VAT is Stripe Tax.
- `Core\Billing\CheckoutService`: `lineItems(plan, cycle, qty)` (base + each resource at its FULL quantity, free band bills 0), `createSession()`, `finalize()`, `syncLocalSubscription()`.
- `Core\Billing\ResourceBilling`: `state()`, `preview()`, `apply(tenant, targets, ?Closure $returnUrls)` (closure: token → [success, cancel]), `applyDueDowngrades()`.
- `Core\Billing\PlanMigrationService::migrate(plan, before, changes)`: stages pending limits `max(new free band, held)`, null = unlimited.
- `Core\Billing\BillingReports`: `invoices()`, `salesReport(from, to)`, `revenueThisMonth()`; VAT home country + boxes from `landlord.vat`.
- `Core\Entitlements\ReconciliationService`: `reconcile(tenant, fixStale)`, `reconcileAll()`.

## Tenancy & operations (L1 slice 4)

- The package OWNS the stancl event map (`Tenancy\TenancyWiring`, `landlord.tenancy.wire`). A host must NOT publish stancl's TenancyServiceProvider stub. Host provisioning steps go in `landlord.provisioning.jobs` (constructed with the tenant); roles/owner go in a bound `Core\Contracts\SeedsTenant`. Never use stancl SeedDatabase.
- `Core\Tenancy\TenantProvisioner::provision([subdomain, company_name, plan_id, owner_name, owner_email, owner_password_hash, email_verified?])` (hash already made) / `ownerId(tenant, email)`.
- `Core\Operators\OperatorNotifier::enrolled()` / `changed()` (after response, never throws) → `Core\Jobs\NotifyOperators` → `OperatorDirectory::emails()`.
- `Core\Metrics\MetricsService::snapshot()` / `series(from, to)` / `backfill(days)`; host counts via `Contracts\CollectsMetrics::today()` into `extras`.
- Commands: `billing:sync-stripe` (run in EVERY Stripe mode), `tenants:snapshot {tenant?}`, `tenants:reconcile {tenant?} {--no-fix}`, `metrics:snapshot {--backfill=}`, `billing:apply-downgrades`. Scheduled by the package unless `landlord.schedule = false`.
- Tests: `tests/Feature` run single-database (no bootstrappers, wiring off); `tests/Tenancy` (TenancyTestCase) run real database-per-tenant on SQLite files.

## HTTP (L1 slice 5)

- Routes: `routes/central.php` (console `landlord.*`, `signup.*`, public `/legal/*`) and `routes/tenant.php` (`impersonate`, `billing.*`). Every console route is behind `landlord.gate`; add a new console route to `landlord.routes` (and `landlord.actions` if the verb is not the action) or it is REFUSED.
- Form Request rules reference landlord tables by MODEL class (`Rule::unique(Plan::class, 'slug')`), never by table name (prefix + connection).
- Never `DB::connection('central')`: use `Model::centralConnection()`.
- Operators: `Http\Controllers\Landlord\UserController` on apex-autentica (groups, SuspensionService). Tenant billing access: `Http\BillingAccess::canManage($user)`. Tenant-screen texts: `Http\Strings::t(key, default, replace)`.
- Inertia page names are Pando's (`Landlord/Plans/Index`, `Billing/Index`, `Signup/Index`…) until the L4 screens ship.

## Seams (L2)

- Query tenants through `Tenant::model()` (a host subclass), never `Tenant::` directly.
- Events (`Core\Events`): TenantProvisioned, TenantSuspended, TenantUnsuspended, SubscriptionChanged, SnapshotSynced, CheckoutFailed. For a deleted tenant use stancl's TenantDeleted.
- Menu: add items to `landlord.nav.extra` (`key,label,icon,route,resource,section`); hidden unless the route exists and the operator can `read` the resource. Shared as `landlordNav`.
- Tenant page tabs: `Core\Contracts\ProvidesTenantTab` in `landlord.tenant.tabs`.
- A failed checkout: dispatch `CheckoutFailed`; never silently fall back to Free.

## Licence (L3, U15-15)

- `Core\Licence\LicenceState::state(tenant, cycle)` / `graceEndsAt()` / `validUntil(tenant, cycle, paying)` / `isAutomaticSuspension()`. Never store the state.
- `Core\Licence\LicenceService::paymentFailed()` / `paid(tenant, periodEnd)` / `enforce()` / `reportEmails()`; driven by `HandleStripeWebhook` and `billing:enforce-grace`.
- Only suspensions with `suspended_by = LicenceState::SYSTEM` are lifted by a payment; never lift an operator's.
- Tenant-side: `Entitlements::licence()` → `[state, validUntil]`.

## Does not exist (yet)

Screens (L4); operator avatars; player enforcement of the licence (the host's: read `licence_valid_until`).
