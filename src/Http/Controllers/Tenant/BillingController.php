<?php

namespace Apex\Landlord\Http\Controllers\Tenant;

use Apex\Landlord\Http\Requests\UpdateBillingDetailsRequest;
use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Http\Requests\UpdateResourcesRequest;
use Apex\Landlord\Core\Models\EntitlementSnapshot;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Tenant;
use Apex\Landlord\Core\Billing\CheckoutService;
use Apex\Landlord\Core\Operators\OperatorNotifier;
use Apex\Landlord\Core\Billing\ResourceBilling;
use Apex\Landlord\Core\Entitlements\SnapshotService;
use Apex\Landlord\Core\Entitlements\StoragePool;
use Apex\Landlord\Http\BillingAccess;
use Apex\Landlord\Http\Strings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Stancl\Tenancy\Database\DatabaseManager as TenantDatabaseManager;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

// Tenant-app billing/settings (Phase D). The tenant IS the Stripe billable but its
// billing data lives CENTRALLY, so subscription/invoices/customer reads run inside
// tenancy()->central(); the plan summary comes cheaply from the local snapshot. Also
// the page that stays reachable while a tenant is suspended (Phase E). Owner-only.
class BillingController extends Controller
{
    public function index(Request $request): Response
    {
        // Viewable by any tenant user (so a suspended workspace shows the notice);
        // billing details + invoices are only loaded for the owner (manager).
        $canManage = BillingAccess::canManage($request->user());

        // Landed here from a signup whose payment never started (U15-14): say so, in this
        // response's flash, so the host's existing flash display shows it.
        $checkoutNotice = null;
        if ($request->query('checkout') === 'failed') {
            $checkoutNotice = Strings::t('billing.flash.checkout_failed',
                'We couldn’t start your payment, so your workspace is on the Free plan for now. Choose your plan again here, or contact us — we’ve been notified.');
            $request->session()->now('error', $checkoutNotice);
        }
        $tenant = tenant();
        $snapshot = EntitlementSnapshot::current();

        $billing = ! $canManage ? ['status' => 'none', 'country' => null, 'vat_number' => null, 'invoices' => []] : tenancy()->central(function () use ($tenant) {
            if (! $tenant->hasStripeId()) {
                return ['status' => 'none', 'country' => null, 'vat_number' => null, 'invoices' => []];
            }

            $sub = $tenant->subscription('default');
            $country = null;
            $vat = null;
            $invoices = [];

            try {
                $customer = $tenant->asStripeCustomer();
                $country = $customer->address->country ?? null;
                $vat = optional($tenant->taxIds()->first())->value;
            } catch (\Throwable $e) {
                // Stripe unreachable — show what we can
            }

            try {
                foreach ($tenant->invoicesIncludingPending() as $invoice) {
                    $si = $invoice->asStripeInvoice();
                    if ($si->status === 'draft') {
                        continue;
                    }
                    $invoices[] = [
                        'number' => $si->number,
                        'date' => Carbon::createFromTimestamp($si->created)->toDateString(),
                        'total' => $si->total / 100,
                        'status' => $si->status,
                        'url' => $si->hosted_invoice_url,
                        'pdf' => $si->invoice_pdf,
                    ];
                }
            } catch (\Throwable $e) {
                // no invoices / unreachable
            }

            return [
                'status' => $sub?->stripe_status ?? 'none',
                'cycle' => null,
                'on_grace_period' => (bool) ($sub?->onGracePeriod()),
                'ends_at' => optional($sub?->ends_at)->toDateString(),
                'country' => $country,
                'vat_number' => $vat,
                'invoices' => $invoices,
            ];
        });

        return Inertia::render(config('landlord.pages.billing', 'Billing/Index'), [
            'checkoutNotice' => $checkoutNotice,   // U15-14 (also in this response's flash)
            'plan' => [
                'name' => $snapshot?->plan_name,
                'status' => $snapshot?->status ?? 'none',
                'limits' => $snapshot?->limits ?? [],
                'features' => array_keys($snapshot?->features ?? []),
                // update10 — storage limit is expressed in the plan's configured unit.
                'storage_unit' => $snapshot?->storage_unit ?: 'MB',
                'storage_key' => config('landlord.storage') ? (string) config('landlord.storage.resource', 'storage') : null,
                // Labels for the limits' keys (the catalogue lives centrally).
                'labels' => tenancy()->central(fn () => \Apex\Landlord\Core\Models\Resource::pluck('label', 'key')->all()),
            ],
            'billing' => $billing,
            // update06 — self-serve resource add-ons state (owner only; no Stripe calls).
            'resources' => $canManage ? app(ResourceBilling::class)->state($tenant) : null,
            'canManage' => $canManage,
            'suspended' => $tenant->isSuspended(),
            'suspendedReason' => $tenant->suspended_reason,
            'rules' => UpdateBillingDetailsRequest::clientRules(),
            // apex-locale's countries live centrally; only the owner (who edits them) needs them.
            'countries' => $canManage ? tenancy()->central(fn () => \Apex\Locale\Models\Country::orderBy('name')->get(['iso2', 'name'])
                ->map(fn ($c) => ['value' => $c->iso2, 'label' => $c->name])->all()) : [],
        ]);
    }

    // update06 — estimated immediate charge (increases) + scheduled reductions for a set
    // of desired allocations, before the tenant commits. Owner only.
    public function resourcesPreview(Request $request, ResourceBilling $billing): JsonResponse
    {
        abort_unless(BillingAccess::canManage($request->user()), 403);
        $data = $request->validate(['targets' => ['required', 'array'], 'targets.*' => ['integer', 'min:0']]);

        return response()->json($billing->preview(tenant(), $data['targets']));
    }

    // update06 — apply resource changes: increases charged now (prorated), reductions
    // scheduled to the next renewal (cap tightens now). Owner only.
    public function resourcesUpdate(UpdateResourcesRequest $request, ResourceBilling $billing): HttpResponse
    {
        // Capture the tenant up front: apply() switches into central context (and back), and
        // on an exception it may not switch back — but this reference stays valid regardless.
        $tenant = tenant();

        try {
            $result = $billing->apply($tenant, $request->validated()['targets'], fn (string $token) => [
                route('billing.resources.checkout.success').'?t='.$token.'&session_id={CHECKOUT_SESSION_ID}',
                route('billing.resources.checkout.cancel').'?t='.$token,
            ]);
        } catch (\RuntimeException $e) {
            $this->restoreTenantConnection($tenant);

            return back()->with('error', $e->getMessage()); // intentional guard message — safe to show
        } catch (\Throwable $e) {
            report($e);
            $this->restoreTenantConnection($tenant);

            return back()->with('error', Strings::t('billing.flash.update_failed', 'We couldn’t update your resources — please try again or contact us.'));
        }

        // apply()'s tenancy()->central() + nested $tenant->run() juggling can leave stancl's
        // `tenant` DB connection purged in this tenant-context request (default still points at
        // `tenant`, but its config was reverted). Without re-establishing it, the session write
        // at request teardown 500s with "Database connection [tenant] not configured".
        $this->restoreTenantConnection($tenant);

        // update08 — a Free/no-subscription tenant is sent to hosted Stripe Checkout to
        // establish a subscription for the added capacity; the return handler finalizes it.
        if (! empty($result['checkout'])) {
            return Inertia::location($result['checkout']);
        }

        $parts = [];
        if (($result['charged'] ?? 0) > 0) {
            $parts[] = Strings::t('billing.flash.charged_part', ':currency:amount charged for the added capacity', ['currency' => config('landlord.currency.symbol'), 'amount' => number_format($result['charged'], 2)]);
        }
        if (! empty($result['scheduled'])) {
            $parts[] = Strings::t('billing.flash.scheduled_part', 'reductions take effect at your next renewal');
        }

        // update07 — notify operators of the self-serve resource change (dispatched after the
        // response, so it never touches this request's tenancy/connection state).
        app(\Apex\Landlord\Core\Operators\OperatorNotifier::class)->changed($tenant, 'Resources changed', $parts ? implode('; ', $parts) : 'updated', $request->user()->email);

        return back()->with('success', $parts
            ? Strings::t('billing.flash.resources_updated_detail', 'Resources updated — :detail.', ['detail' => implode('; ', $parts)])
            : Strings::t('billing.flash.resources_updated', 'Resources updated.'));
    }

    // update08 — return from the hosted Checkout a Free/no-subscription tenant used to buy
    // resources: confirm payment, mirror the subscription, re-sync the snapshot (capacity live),
    // notify operators, and land back on Billing. One-time-token guarded.
    public function resourcesCheckoutSuccess(Request $request, CheckoutService $checkout): RedirectResponse
    {
        $tenant = tenant();
        $token = (string) $request->query('t');
        $ok = false;

        try {
            // The token was cached by ResourceBilling::apply() inside tenancy()->central(), so
            // read it (and do all the Stripe/snapshot work) in central context too — the tenant
            // cache is a separate, prefixed store (CacheTenancyBootstrapper).
            tenancy()->central(function () use ($tenant, $token, $checkout, $request, &$ok) {
                if (Cache::pull(ResourceBilling::checkoutCacheKey($tenant)) !== $token) {
                    return; // invalid / expired token → $ok stays false, no side effects
                }
                $ok = true;

                $res = $checkout->finalize($tenant, (string) $request->query('session_id'));
                if ($res) {
                    // The base price identifies the plan; keep the tenant on its plan (Free
                    // stays Free) but re-point plan_id from the subscription for good measure.
                    $priceIds = array_map(fn ($i) => $i->price->id, $res['subscription']->items->data);
                    $plan = Plan::where(fn ($q) => $q->whereIn('stripe_price_monthly_id', $priceIds)->orWhereIn('stripe_price_annual_id', $priceIds))->first();
                    if ($plan) {
                        $tenant->update(['plan_id' => $plan->id]);
                    }
                }
                // Re-mirror from the new subscription (build reads central; the write happens in
                // a nested $tenant->run()). Purchased capacity (incl. storage) is now reserved.
                app(SnapshotService::class)->sync($tenant, true);
                app(StoragePool::class)->checkAndAlert();
            });
        } catch (\Throwable $e) {
            report($e);
        }

        // The central()/run() juggling above can leave the `tenant` connection purged; restore
        // it so the redirect's session write succeeds (see restoreTenantConnection()).
        $this->restoreTenantConnection($tenant);

        if (! $ok) {
            return redirect()->route('billing.index')->with('error', Strings::t('billing.flash.checkout_expired', 'That checkout link has expired — please try again.'));
        }

        // update07 — notify operators of the self-serve purchase (dispatched after the response).
        app(OperatorNotifier::class)->changed($tenant, 'Resources added', 'Purchased add-ons via checkout', $tenant->billing_email);

        return redirect()->route('billing.index')->with('success', Strings::t('billing.flash.resources_added', 'Resources added — your new capacity is live.'));
    }

    // update08 — return from an abandoned billing Checkout: nothing was charged or changed. No
    // token guard needed (no side effects); the cached token simply expires.
    public function resourcesCheckoutCancel(Request $request): RedirectResponse
    {
        return redirect()->route('billing.index')->with('error', Strings::t('billing.flash.checkout_cancelled', 'Checkout cancelled — no changes were made.'));
    }

    // Re-establish the current tenant's DB connection after billing work that entered central
    // context. stancl's central()/run() re-entrancy can leave the `tenant` connection purged
    // while `database.default` still points at it; connectToTenant() recreates the connection,
    // config and default — which the session write at request teardown depends on. Guarded so a
    // hiccup here never masks the real result.
    private function restoreTenantConnection(?Tenant $tenant): void
    {
        try {
            if ($tenant) {
                app(TenantDatabaseManager::class)->connectToTenant($tenant);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function update(UpdateBillingDetailsRequest $request): RedirectResponse
    {
        abort_unless(BillingAccess::canManage($request->user()), 403);

        $data = $request->validated();

        $tenant = tenant();

        // Stripe is called straight away: an outage (or a bad key) used to end in a server error
        // page. Now it is reported and the customer is told, like the resources change.
        try {
            tenancy()->central(function () use ($tenant, $data) {
            $tenant->createOrGetStripeCustomer();
            $tenant->syncStripeCustomerDetails();
            $tenant->updateStripeCustomer(['address' => ['country' => strtoupper($data['country'])]]);
            if (! empty($data['vat_number'])) {
                try {
                    if (! $tenant->taxIds()->contains(fn ($t) => $t->value === $data['vat_number'])) {
                        $tenant->createTaxId('eu_vat', $data['vat_number']);
                    }
                } catch (\Throwable $e) {
                    // invalid/duplicate VAT id — ignore
                }
            }
            });
        } catch (\Throwable $e) {
            report($e);
            $this->restoreTenantConnection($tenant);

            return back()->with('error', Strings::t('billing.flash.details_failed', 'We couldn’t save your billing details — please try again or contact us.'));
        }

        return back()->with('success', Strings::t('billing.flash.details_updated', 'Billing details updated.'));
    }
}
