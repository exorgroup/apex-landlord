<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Http\Requests\StoreTenantRequest;
use Apex\Landlord\Http\Requests\SubscribeTenantRequest;
use Apex\Landlord\Http\Requests\SuspendTenantRequest;
use Apex\Landlord\Core\Models\Coupon;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Resource;
use Apex\Landlord\Core\Models\Tenant;
use Apex\Landlord\Core\Models\TermsAcceptance;
use Apex\Landlord\Core\Entitlements\SnapshotService;
use Apex\Landlord\Core\Licence\LicenceState;
use Apex\Landlord\Core\Entitlements\StoragePool;
use Apex\Landlord\Core\Mail\TemplatedMail;
use Apex\Landlord\Core\Operators\OperatorNotifier;
use Apex\Landlord\Core\Tenancy\TenantProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

// Tenants directory + detail (central console, Phase B). Read-only. Usage counts
// are read LIVE from each tenant DB via $tenant->run() — fine at this scale; a
// cached snapshot replaces it in Phase D (MULTITENANCY.md §5). Provisioning,
// edit and impersonation come in B4/B5.
class TenantController extends Controller
{
    private const SORTABLE = ['id', 'created_at'];

    public function __construct(private SnapshotService $snapshots, private StoragePool $storagePool) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $sort = in_array($request->query('sort'), self::SORTABLE, true) ? $request->query('sort') : 'created_at';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->query('perPage', 10);

        $tenants = Tenant::model()::query()
            ->with('domains')
            ->when($search !== '', fn ($q) => $q->where('id', 'like', "%{$search}%"))
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        // Columns are driven by the resource catalogue (so new resources show up).
        $resourceColumns = Resource::orderBy('sort_order')->get(['key', 'label', 'unit'])
            ->map(fn (Resource $r) => ['key' => $r->key, 'label' => $r->label, 'unit' => $r->unit])->all();

        // Live per-tenant usage (current page only), keyed by resource.
        $tenants->getCollection()->transform(function (Tenant $t) {
            $usage = $this->liveUsage($t);

            return [
                'id' => $t->id,
                'company' => $t->company_name,
                'domain' => optional($t->domains->first())->domain,
                'plan' => $usage['plan'] ?? '—', // resolved plan name from the snapshot
                'cycle' => $usage['cycle'] ?? null,
                'usage' => $usage,
                'ok' => $usage['ok'] ?? false,
                'suspended' => $t->isSuspended(),
                'licence' => $this->licence($t, $usage['cycle'] ?? null),
            ];
        });

        return Inertia::render(config('landlord.pages.tenants', 'Landlord/Tenants/Index'), [
            'tenants' => $tenants,
            'resourceColumns' => $resourceColumns,
            'filters' => compact('search', 'sort', 'direction', 'perPage'),
            // Published plans for the provisioning modal.
            'plans' => Plan::where('is_published', true)->orderBy('sort_order')->get(['id', 'name']),
            'rules' => ['store' => StoreTenantRequest::clientRules(), 'suspend' => SuspendTenantRequest::clientRules()],
            'suspendCategories' => SuspendTenantRequest::CATEGORIES,
        ]);
    }

    // Provision a tenant (MULTITENANCY.md §7): create the tenant (fires the
    // CreateDatabase → Migrate → Seed pipeline), add its domain, and create the
    // owner (Super Admin) inside the new tenant DB with a one-time password the
    // operator relays. Runs synchronously — the request waits for provisioning.
    public function store(StoreTenantRequest $request, TenantProvisioner $provisioner): RedirectResponse
    {
        $data = $request->validated();
        $tempPassword = Str::password(12);

        // Storage pool guard (§4.6): a new tenant reserves its plan's free-included storage.
        $plan = Plan::with('resources')->find($data['plan_id']);
        if ($plan && ($deny = $this->storagePool->denyForSale($this->storagePool->requestedReserved($plan, [])))) {
            return back()->with('error', $deny);
        }

        try {
            $tenant = $provisioner->provision([
                'subdomain' => $data['subdomain'],
                'company_name' => $data['company_name'],
                'plan_id' => $data['plan_id'],
                'owner_name' => $data['owner_name'],
                'owner_email' => $data['owner_email'],
                'owner_password_hash' => Hash::make($tempPassword),
                'email_verified' => true, // operator-provisioned accounts are trusted
            ]);
        } catch (\Throwable $e) {
            return back()->with('error', 'Provisioning failed: '.$e->getMessage());
        }

        $this->storagePool->checkAndAlert();

        // update07 — notify operators of the operator-provisioned enrollment.
        app(OperatorNotifier::class)->enrolled($tenant, 'operator', $plan?->name, null, $data['owner_email']);

        return redirect()
            ->route('landlord.tenants.show', $tenant->id)
            // The password apart from the message, so the page can show it until the operator has
            // copied it (a success report closes by itself). Shown once: it is never stored.
            ->with('success', "Tenant \"{$tenant->id}\" provisioned.")
            ->with('owner_password', ['email' => $data['owner_email'], 'password' => $tempPassword]);
    }

    public function show(Tenant $tenant): Response
    {
        // One count per `landlord.resources` entry (Pando: displays, users, zones) + DB health.
        $resourceModels = (array) config('landlord.resources', []);
        $detail = array_fill_keys(array_keys($resourceModels), null) + ['migrations' => null, 'tables' => null, 'ok' => false];

        $users = [];

        try {
            $detail = $tenant->run(function () use (&$users, $resourceModels) {
                $userModel = config('auth.providers.users.model');
                $users = $userModel::orderBy('id')->get()->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    // spatie roles (e.g. Pando's tenant side) or apex-autentica groups
                    'roles' => match (true) {
                        method_exists($u, 'getRoleNames') => $u->getRoleNames(),
                        method_exists($u, 'getGroupNames') => $u->getGroupNames(),
                        default => [],
                    },
                ])->all();

                return array_map(fn (string $model) => $model::count(), $resourceModels) + [
                    'migrations' => DB::table('migrations')->count(),
                    'tables' => count(Schema::getTables()),
                    'ok' => true,
                ];
            });
        } catch (\Throwable $e) {
            // tenant DB unreachable / not provisioned — surfaced as ok=false
        }

        return Inertia::render(config('landlord.pages.tenant', 'Landlord/Tenants/Show'), [
            'tenant' => [
                'id' => $tenant->id,
                'company' => $tenant->company_name,
                'billing_email' => $tenant->billing_email,
                'domains' => $tenant->domains->pluck('domain'),
                'created_at' => optional($tenant->created_at)->toDateString(),
                'db_name' => $tenant->database()->getName(),
                'db_username' => $tenant->getInternal('db_username'),
            ],
            'licence' => $this->licence($tenant, $this->snapshots->build($tenant)['cycle']),
            'suspension' => [
                'suspended' => $tenant->isSuspended(),
                'category' => $tenant->suspended_category,
                'reason' => $tenant->suspended_reason,
                'by' => $tenant->suspended_by,
                'at' => $tenant->suspended_at ? (string) $tenant->suspended_at : null,
            ],
            'db' => $detail,
            // Labels for the counts in `db` (keys of `landlord.resources`), from the catalogue.
            'resourceLabels' => Resource::pluck('label', 'key'),
            'users' => $users,
            // update05 — Terms acceptances recorded for this tenant's owner email(s).
            'termsAcceptances' => TermsAcceptance::where('tenant_id', $tenant->id)
                ->orderByDesc('accepted_at')
                ->get()
                ->map(fn (TermsAcceptance $a) => [
                    'email' => $a->email,
                    'version' => $a->version,
                    'accepted_at' => optional($a->accepted_at)->format('j M Y, H:i'),
                    'ip_address' => $a->ip_address,
                ]),
            'plans' => $this->plansPayload(),
            'subscription' => $this->subscriptionSummary($tenant),
            // Host tabs (Core\Contracts\ProvidesTenantTab), each isolated: a failing tab shows an error.
            'tabs' => $this->tabs($tenant),
            'coupons' => Coupon::where('is_active', true)->whereNotNull('stripe_promotion_code_id')->get(['id', 'name', 'code']),
            'rules' => ['suspend' => SuspendTenantRequest::clientRules(), 'subscribe' => SubscribeTenantRequest::clientRules()],
            'suspendCategories' => SuspendTenantRequest::CATEGORIES,
            'countries' => $this->countries(),
        ]);
    }

    // ── Billing (C3) ─────────────────────────────────────────────
    // Subscribe a tenant to a plan, or change its plan / add-ons. Multi-item, with
    // per-item VAT (Tenant::priceTaxRates) and invoice collection (no card needed).
    public function subscribe(SubscribeTenantRequest $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validated();

        $plan = Plan::with('resources')->findOrFail($data['plan_id']);
        $prices = $this->buildPrices($plan, $data['cycle'], $data['addons'] ?? []);
        $promoId = ! empty($data['coupon_id'])
            ? Coupon::where('id', $data['coupon_id'])->where('is_active', true)->value('stripe_promotion_code_id')
            : null;

        if (! isset($prices[$plan->{$data['cycle'] === 'annual' ? 'stripe_price_annual_id' : 'stripe_price_monthly_id'}])) {
            return back()->with('error', 'This plan has no Stripe price for that cycle yet — run “Sync to Stripe” on Plans first.');
        }

        // Storage pool guard (§4.6): would this tenant's new storage reservation fit the pool?
        if ($deny = $this->storagePool->denyForSale($this->storagePool->requestedReserved($plan, $data['addons'] ?? []), $tenant->getKey())) {
            return back()->with('error', $deny);
        }

        try {
            // Ensure the Stripe customer exists with up-to-date name/email, then set the
            // billing country + VAT number so Stripe Tax can compute VAT / reverse charge
            // (address is set AFTER syncStripeCustomerDetails so it isn't cleared).
            $tenant->createOrGetStripeCustomer();
            $tenant->syncStripeCustomerDetails();
            $tenant->updateStripeCustomer(['address' => ['country' => strtoupper($data['country'])]]);
            if (! empty($data['vat_number'])) {
                try {
                    if (! $tenant->taxIds()->contains(fn ($t) => $t->value === $data['vat_number'])) {
                        $tenant->createTaxId('eu_vat', $data['vat_number']);
                    }
                } catch (\Throwable $e) {
                    // invalid/duplicate VAT id — Stripe Tax then treats the customer as untaxed-exempt-less
                }
            }

            if ($tenant->subscribed('default')) {
                $swap = [];
                foreach ($prices as $pid => $qty) {
                    $swap[$pid] = ['quantity' => $qty];
                }
                $tenant->subscription('default')->swapAndInvoice($swap);
            } else {
                $builder = $tenant->newSubscription('default');
                foreach ($prices as $pid => $qty) {
                    $builder->price($pid, $qty);
                }
                $subOptions = ['days_until_due' => 14];
                if ($promoId) {
                    $subOptions['discounts'] = [['promotion_code' => $promoId]];
                }
                $builder->createAndSendInvoice([], $subOptions);
            }
        } catch (\Throwable $e) {
            return back()->with('error', 'Subscription failed: '.$e->getMessage());
        }

        $oldPlanName = $tenant->plan_id ? Plan::where('id', $tenant->plan_id)->value('name') : null; // before the swap
        $tenant->update(['plan_id' => $plan->id]); // keep the tenant's current plan accurate
        $this->snapshots->sync($tenant, true);           // re-mirror the new plan/quantities (Phase D1)
        $this->storagePool->checkAndAlert();

        // update07 — notify operators of the plan change (from → to).
        app(OperatorNotifier::class)->changed($tenant, 'Plan changed',
            ($oldPlanName ? $oldPlanName.' → ' : '').$plan->name.' ('.$data['cycle'].')', $request->user()?->email);

        return back()->with('success', "Tenant subscribed to {$plan->name} ({$data['cycle']}).");
    }

    public function cancel(Tenant $tenant): RedirectResponse
    {
        if ($tenant->subscribed('default')) {
            $tenant->subscription('default')->cancel();
            $this->snapshots->sync($tenant, true);
            app(OperatorNotifier::class)->changed($tenant, 'Cancelled', 'Cancels at the end of the billing period', optional(request()->user())->email);
        }

        return back()->with('success', 'Subscription will cancel at the end of the billing period.');
    }

    public function resume(Tenant $tenant): RedirectResponse
    {
        $sub = $tenant->subscription('default');
        if ($sub && $sub->onGracePeriod()) {
            $sub->resume();
            $this->snapshots->sync($tenant, true);
            app(OperatorNotifier::class)->changed($tenant, 'Resumed', 'Subscription resumed', optional(request()->user())->email);

            return back()->with('success', 'Subscription resumed.');
        }

        return back()->with('error', 'Subscription is not in a resumable state.');
    }

    // Suspend a tenant (Phase E): block its signage app (except billing) with a reason,
    // and email the owner the reason via the tenant_suspended template. Reversible.
    public function suspend(SuspendTenantRequest $request, Tenant $tenant, TemplatedMail $mail): RedirectResponse
    {
        $data = $request->validated();

        $tenant->forceFill([
            'suspended_at' => now(),
            'suspended_category' => $data['category'],
            'suspended_reason' => $data['reason'],
            'suspended_by' => $request->user()?->email,
        ])->save();
        \Apex\Landlord\Core\Events\TenantSuspended::dispatch($tenant, $data['category'], $data['reason'], $request->user()?->email);

        $mail->send('tenant_suspended', (string) $tenant->billing_email, [
            'owner_name' => $this->ownerName($tenant),
            'tenant' => $tenant->getKey(),
            'category' => $data['category'],
            'reason' => $data['reason'],
        ], null, [], null, [
            ['Workspace', $tenant->getKey()],
            ['Category', $data['category']],
        ]);

        return back()->with('success', "Tenant \"{$tenant->id}\" suspended — the owner has been emailed.");
    }

    // Reactivate a suspended tenant + email the owner the resume notice.
    public function unsuspend(Tenant $tenant, TemplatedMail $mail): RedirectResponse
    {
        $tenant->forceFill([
            'suspended_at' => null,
            'suspended_category' => null,
            'suspended_reason' => null,
            'suspended_by' => null,
        ])->save();
        \Apex\Landlord\Core\Events\TenantUnsuspended::dispatch($tenant);

        $mail->send('tenant_resumed', (string) $tenant->billing_email, [
            'owner_name' => $this->ownerName($tenant),
            'tenant' => $tenant->getKey(),
        ], null, [], null, [
            ['Workspace', $tenant->getKey()],
        ]);

        return back()->with('success', "Tenant \"{$tenant->id}\" reactivated.");
    }

    /** Countries for the billing address (apex-locale), as select options. */
    private function countries(): array
    {
        return \Apex\Locale\Models\Country::orderBy('name')->get(['iso2', 'name'])
            ->map(fn ($c) => ['value' => $c->iso2, 'label' => $c->name])->all();
    }

    /** @return list<array{key: string, label: string, data: ?array, error: ?string}> */
    private function tabs(Tenant $tenant): array
    {
        return array_map(function (string $class) use ($tenant) {
            /** @var \Apex\Landlord\Core\Contracts\ProvidesTenantTab $tab */
            $tab = app($class);
            try {
                return ['key' => $tab->key(), 'label' => $tab->label(), 'data' => $tab->data($tenant), 'error' => null];
            } catch (\Throwable $e) {
                report($e);

                return ['key' => $tab->key(), 'label' => $tab->label(), 'data' => null, 'error' => 'This section could not be loaded.'];
            }
        }, (array) config('landlord.tenant.tabs', []));
    }

    /** Licence (U15-15) for the console: state, end of grace, the landlord report address. */
    private function licence(Tenant $tenant, ?string $cycle): array
    {
        return [
            'state' => LicenceState::state($tenant, $cycle),
            'grace_ends_at' => LicenceState::graceEndsAt($tenant, $cycle)?->toIso8601String(),
            'automatic_suspension' => LicenceState::isAutomaticSuspension($tenant),
            'report_email' => $tenant->billing_report_email,
        ];
    }

    /** A-4: where this tenant's billing alerts go on the landlord side (blank = the central default). */
    public function updateReportEmail(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate(['report_email' => ['nullable', 'email', 'max:255']]);
        $tenant->forceFill(['billing_report_email' => $data['report_email'] ?: null])->save();

        return back()->with('success', 'Report email saved.');
    }

    // The owner's display name from inside the tenant DB (first user), or the company.
    private function ownerName(Tenant $tenant): string
    {
        try {
            return $tenant->run(fn () => config('auth.providers.users.model')::orderBy('id')->value('name')) ?: ($tenant->company_name ?? $tenant->getKey());
        } catch (\Throwable $e) {
            return $tenant->company_name ?? $tenant->getKey();
        }
    }

    // Permanently delete a tenant. Irreversible: cancels Stripe billing immediately,
    // then drops the tenant database + its scoped MySQL user (DeleteDatabase pipeline).
    // Guarded by typing the exact tenant id. The Stripe customer is kept for invoice
    // history (its subscription is cancelled, so no further charges).
    public function destroy(Request $request, Tenant $tenant): RedirectResponse
    {
        $request->validate(
            ['confirm' => ['required', Rule::in([$tenant->getKey()])]],
            ['confirm.required' => 'Type the tenant id to confirm.', 'confirm.in' => 'That does not match the tenant id.'],
        );

        $id = $tenant->getKey();
        $warning = '';

        try {
            if ($tenant->subscribed('default')) {
                $tenant->subscription('default')->cancelNow(); // stop billing immediately
            }
            $tenant->subscriptions->each(fn ($s) => $s->items()->delete());
            $tenant->subscriptions()->delete(); // tidy local Cashier rows
        } catch (\Throwable $e) {
            report($e);
            $warning = ' Stripe could not be reached to cancel billing — cancel the subscription manually.';
        }

        $tenant->delete(); // fires DeleteDatabase: drops the tenant DB + scoped MySQL user

        return redirect()->route('landlord.tenants.index')->with('success', "Tenant \"{$id}\" deleted.".$warning);
    }

    // [priceId => quantity] for the chosen plan + cycle. Base item qty 1; each resource
    // item qty = the TOTAL selected (graduated Stripe price handles the free @€0 band).
    private function buildPrices(Plan $plan, string $cycle, array $addons): array
    {
        $col = $cycle === 'annual' ? 'stripe_price_annual_id' : 'stripe_price_monthly_id';
        $prices = [];
        if ($plan->{$col}) {
            $prices[$plan->{$col}] = 1;
        }
        foreach ($plan->resources as $resource) {
            $qty = (int) ($addons[$resource->key] ?? 0);
            $pid = $resource->pivot->{$col};
            if ($qty > 0 && $pid) {
                $prices[$pid] = $qty;
            }
        }

        return $prices;
    }

    // Reverse map: Stripe price id → what it represents (for reading subscriptions).
    private function priceIndex(): array
    {
        $idx = [];
        foreach (Plan::with('resources')->get() as $p) {
            foreach (['monthly' => 'stripe_price_monthly_id', 'annual' => 'stripe_price_annual_id'] as $cycle => $col) {
                if ($p->{$col}) {
                    $idx[$p->{$col}] = ['plan' => $p->name, 'cycle' => $cycle, 'kind' => 'base'];
                }
            }
            foreach ($p->resources as $r) {
                foreach (['monthly' => 'stripe_price_monthly_id', 'annual' => 'stripe_price_annual_id'] as $cycle => $col) {
                    if ($r->pivot->{$col}) {
                        $idx[$r->pivot->{$col}] = ['plan' => $p->name, 'cycle' => $cycle, 'kind' => 'resource', 'resource_label' => $r->label];
                    }
                }
            }
        }

        return $idx;
    }

    private function subscriptionSummary(Tenant $tenant): ?array
    {
        $sub = $tenant->subscription('default');
        if (! $sub) {
            return null;
        }

        $idx = $this->priceIndex();
        $base = null;
        $addons = [];
        foreach ($sub->items as $item) {
            $meta = $idx[$item->stripe_price] ?? null;
            if ($meta && $meta['kind'] === 'base') {
                $base = $meta;
            } else {
                $addons[] = ['label' => $meta['resource_label'] ?? $item->stripe_price, 'qty' => $item->quantity];
            }
        }

        return [
            'status' => $sub->stripe_status,
            'plan' => $base['plan'] ?? '—',
            'cycle' => $base['cycle'] ?? '—',
            'on_grace_period' => $sub->onGracePeriod(),
            'canceled' => $sub->canceled(),
            'ends_at' => optional($sub->ends_at)->toDateString(),
            'addons' => $addons,
        ];
    }

    // Published plans (+ resources) for the subscribe modal.
    private function plansPayload(): array
    {
        return Plan::with('resources')->where('is_published', true)->where('is_custom', false)->orderBy('sort_order')->get()->map(fn (Plan $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'is_free' => $p->is_free,
            'price_monthly' => $p->base_price_monthly,
            'price_annual' => $p->base_price_annual,
            // From the graduated tiers (the pivot `base` column is gone): what is included free, the
            // cap (null = unlimited) and the tiers themselves, for the quantity field and its price.
            'resources' => $p->resources->map(function ($r) {
                $tiers = json_decode($r->pivot->tiers ?? '[]', true) ?: [];
                $first = $tiers[0] ?? null;

                return [
                    'key' => $r->key,
                    'label' => $r->label,
                    'unit' => $r->unit,
                    'included' => $first && (float) $first['unit_price'] === 0.0 ? (int) ($first['up_to'] ?? 0) : 0,
                    'max' => $tiers ? (end($tiers)['up_to'] ?? null) : null,
                    'tiers' => $tiers,
                    'addonable' => (bool) $r->pivot->stripe_price_monthly_id,
                ];
            })->values(),
        ])->all();
    }

    // Impersonate a tenant user (B5): mint a one-time token and redirect to the
    // tenant subdomain's /impersonate route, which logs the operator in there. A
    // GET so the UI is a plain target="_blank" link → opens in a NEW TAB natively.
    public function impersonate(Request $request, Tenant $tenant, string $user): RedirectResponse
    {
        $exists = $tenant->run(fn () => config('auth.providers.users.model')::whereKey($user)->exists());
        abort_unless($exists, 404);

        $token = tenancy()->impersonate($tenant, $user, (string) config('landlord.impersonation.redirect', '/dashboard'), 'web');

        $label = optional($tenant->domains->first())->domain;
        $url = $request->getScheme().'://'.$label.'.'.$request->getHttpHost().'/impersonate/'.$token->token;

        return redirect()->away($url);
    }

    // Live usage per catalogue resource (count for countables; GB for storage), read
    // from the tenant DB. Resources without a configured counter come back absent (—).
    private function liveUsage(Tenant $tenant): array
    {
        try {
            return $tenant->run(function () {
                $snap = \Apex\Landlord\Core\Models\EntitlementSnapshot::current();
                $out = ['ok' => true, 'plan' => optional($snap)->plan_name, 'cycle' => optional($snap)->cycle];
                // The landlord's own config (it read Pando's `entitlements.*` keys, so showed nothing).
                foreach ((array) config('landlord.resources', []) as $key => $model) {
                    $out[$key] = (int) $model::count();
                }
                if (null !== ($bytes = \Apex\Landlord\Core\Entitlements\Entitlements::storageBytesUsed())) {
                    $out[(string) config('landlord.storage.resource', 'storage')] = round($bytes / (1024 ** 2), 2); // MB
                }

                return $out;
            });
        } catch (\Throwable $e) {
            return ['ok' => false];
        }
    }
}
