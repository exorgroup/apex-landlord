<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Core\Events\CheckoutFailed;
use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Http\Requests\StoreSignupRequest;
use Apex\Landlord\Core\Models\LegalDocument;
use Apex\Landlord\Core\Models\PendingSignup;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\PlanAccessCode;
use Apex\Landlord\Core\Models\Tenant;
use Apex\Landlord\Core\Models\TermsAcceptance;
use Apex\Landlord\Core\Billing\CheckoutService;
use Apex\Landlord\Core\Billing\GraduatedPricing;
use Apex\Landlord\Core\Operators\OperatorNotifier;
use Apex\Landlord\Core\Entitlements\SnapshotService;
use Apex\Landlord\Core\Entitlements\StoragePool;
use Apex\Landlord\Core\Billing\StripeSync;
use Apex\Landlord\Core\Mail\TemplatedMail;
use Apex\Landlord\Core\Tenancy\TenantProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

// Phase E — public self-serve signup (central domain). Flow (MULTITENANCY.md §11):
// form → park a PendingSignup + email a verify link (nothing provisioned/charged) →
// owner clicks verify → provision the tenant. FREE auto-logs straight in; PAID
// provisions on the Free plan, then redirects to hosted Stripe Checkout — on payment
// the plan is upgraded and the owner is logged in (E3). Verify-before-provision/charge.
class SignupController extends Controller
{
    public function __construct(
        private TenantProvisioner $provisioner,
        private SnapshotService $snapshots,
        private TemplatedMail $mail,
        private StoragePool $storagePool,
        private CheckoutService $checkout,
    ) {}

    public function create(): Response
    {
        return Inertia::render(config('landlord.pages.signup', 'Signup/Index'), $this->pageProps());
    }

    /** What every signup page gets: plans, the domain, the Terms, the legal links and the form's rules. */
    private function pageProps(array $extra = []): array
    {
        return [
            'plans' => $this->plansPayload(),
            'centralDomain' => config('tenancy.central_domains')[0] ?? 'localhost',
            'terms' => $this->termsPayload(),
            // Every published document, read in a dialog on the page (the Terms with "I agree").
            'documents' => $this->documentsPayload(),
            'legal' => LegalDocument::PATHS,
            'rules' => StoreSignupRequest::clientRules(),
        ] + $extra;
    }

    // update03 — coded signup: same page, but carrying an access code. The private plan
    // is NOT in the payload (no leak); it's fetched via resolveCode once the entered email
    // matches the code's bound email. An invalid/expired code just shows the public plans.
    public function createWithCode(string $code): Response
    {
        return Inertia::render(config('landlord.pages.signup', 'Signup/Index'), $this->pageProps(['accessCode' => $code]));
    }

    // The current published Terms & Conditions, for the signup accept-gate modal.
    private function termsPayload(): ?array
    {
        return $this->documentsPayload()['terms'];
    }

    /** @return array<string, ?array{label: string, version: string, effective_date: ?string, html: string}> null = not published */
    private function documentsPayload(): array
    {
        return collect(LegalDocument::KEYS)->mapWithKeys(function (string $key) {
            $d = LegalDocument::current($key);

            return [$key => $d ? [
                'label' => LegalDocument::LABELS[$key],
                'version' => $d->version,
                'effective_date' => optional($d->effective_date)->format('j F Y'),
                'html' => $d->body,
            ] : null];
        })->all();
    }

    // Reveal the private plan ONLY when the code is redeemable AND the entered email matches
    // the bound email. Otherwise return null — never distinguish "bad code" from "wrong email"
    // (no enumeration, no confirmation that a hidden plan exists).
    public function resolveCode(Request $request, string $code): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email']]);

        $access = PlanAccessCode::with('plan.features', 'plan.resources')->where('code', $code)->first();
        if (! $access || ! $access->isRedeemable() || ! $access->matchesEmail($data['email'])) {
            return response()->json(['plan' => null]);
        }

        return response()->json(['plan' => $this->planPayload($access->plan)]);
    }

    public function store(StoreSignupRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // Storage pool guard (update01.md §4.6): refuse before parking if the platform
        // storage pool can't fit this request (the free-included band counts too).
        $plan = Plan::with('resources')->find($data['plan_id']);
        if ($plan && ($deny = $this->storagePool->denyForSale($this->storagePool->requestedReserved($plan, $data['addons'] ?? [])))) {
            return back()->withInput()->withErrors(['addons' => $deny]);
        }

        $pending = PendingSignup::create([
            'token' => Str::random(64),
            'company_name' => $data['company_name'],
            'subdomain' => $data['subdomain'],
            'owner_name' => $data['owner_name'],
            'owner_email' => $data['owner_email'],
            'password_hash' => Hash::make($data['password']),
            'plan_id' => $data['plan_id'],
            'cycle' => $data['cycle'],
            'addons' => $data['addons'] ?? [],
            'coupon_code' => $data['coupon_code'] ?? null,
            'access_code' => $data['access_code'] ?? null, // update03 — consumed on payment
            'expires_at' => now()->addDay(),
        ]);

        // update05 — record the Terms acceptance at the moment of signing. Version is
        // resolved server-side (never trusted from the client); tenant_id is back-linked
        // on provision (verify). Captured even if payment is later abandoned.
        TermsAcceptance::create([
            'email' => $pending->owner_email,
            'document_key' => 'terms',
            'version' => optional(LegalDocument::current('terms'))->version ?? 'unversioned',
            'accepted_at' => now(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $this->mail->send('signup_verification', $pending->owner_email,
            ['company' => $pending->company_name],
            null, [],
            route('signup.verify', ['token' => $pending->token]), // CTA button
        );

        return redirect()->route('signup.sent', ['email' => $pending->owner_email]);
    }

    public function sent(Request $request): Response
    {
        return Inertia::render(config('landlord.pages.signup_sent', 'Signup/Sent'), [
            'email' => $request->query('email'),
        ]);
    }

    // The emailed verify link: confirm the email, then provision + auto-login.
    public function verify(string $token, Request $request): RedirectResponse
    {
        $pending = PendingSignup::where('token', $token)->first();

        if (! $pending || $pending->isExpired()) {
            return redirect()->route('signup')
                ->with('error', 'That verification link is invalid or has expired. Please sign up again.');
        }

        if (! $pending->verified_at) {
            $pending->update(['verified_at' => now()]);
        }

        $plan = Plan::with('resources')->find($pending->plan_id);
        $isPaidPlan = $plan && ! $plan->is_free;
        $freePlanId = Plan::where('is_free', true)->value('id');
        $cycle = $pending->cycle;
        $addons = $pending->addons ?? [];
        $email = $pending->owner_email;

        try {
            // Paid PLANS provision on the FREE plan first, so an abandoned checkout leaves
            // a Free workspace — never paid entitlements without payment. A Free plan
            // provisions as itself; any overage on it is paid at checkout too (§4.7).
            $tenant = $this->provisioner->provision([
                'subdomain' => $pending->subdomain,
                'company_name' => $pending->company_name,
                'plan_id' => $isPaidPlan ? $freePlanId : $pending->plan_id,
                'owner_name' => $pending->owner_name,
                'owner_email' => $email,
                'owner_password_hash' => $pending->password_hash,
                'email_verified' => true, // the central verify step proves the email
            ]);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('signup')
                ->with('error', 'We could not finish setting up your workspace. Please try again or contact support.');
        }

        // update05 — back-link the Terms acceptance to the provisioned tenant (audit).
        TermsAcceptance::where('email', $email)->whereNull('tenant_id')->update(['tenant_id' => $tenant->getKey()]);

        $couponCode = $pending->coupon_code;
        $accessCode = $pending->access_code; // update03 — carried into checkout metadata
        $pending->delete();

        $this->storagePool->checkAndAlert(); // the free-included storage is now reserved

        // update07 — notify operators of the new enrollment (the plan the tenant chose).
        app(OperatorNotifier::class)->enrolled($tenant, 'self-serve', $plan?->name, $cycle, $email);

        // Any positive charge (paid base OR graduated overage on ANY plan, incl. Free) →
        // hosted Stripe Checkout; otherwise straight into the free workspace (§4.7).
        if ($plan && $this->hasCharge($plan, $cycle, $addons)) {
            return $this->startCheckout($request, $tenant, $plan, $cycle, $addons, $couponCode, $accessCode);
        }

        // A PAID plan with nothing to charge was provisioned on Free (above) and would stay
        // there silently: the customer did not get what they chose (U15-14, case A).
        if ($isPaidPlan) {
            return $this->checkoutFailed($request, $tenant, $plan, $cycle, CheckoutFailed::NO_CHARGE,
                "The {$plan->name} plan costs nothing in the {$cycle} cycle, so no payment was taken and the workspace is on Free.");
        }

        return $this->autoLogin($request, $tenant, $this->provisioner->ownerId($tenant, $email));
    }

    // Whether the plan + chosen quantities incur any charge in the cycle (paid base or
    // graduated overage on any resource) — drives free-vs-checkout routing (§4.7).
    private function hasCharge(Plan $plan, string $cycle, array $addons): bool
    {
        $base = $cycle === 'annual' ? $plan->base_price_annual : $plan->base_price_monthly;
        if ((float) $base > 0) {
            return true;
        }
        foreach ($plan->resources as $r) {
            $tiers = json_decode($r->pivot->tiers ?? '[]', true) ?: [];
            if (GraduatedPricing::price($tiers, (int) ($addons[$r->key] ?? 0)) > 0) {
                return true;
            }
        }

        return false;
    }

    // Send a paid signup to hosted Stripe Checkout for its subscription (base + add-on
    // items); VAT is computed by Stripe Tax on the session. A
    // one-time token guards the return URLs so only our redirect can trigger auto-login.
    private function startCheckout(Request $request, Tenant $tenant, Plan $plan, string $cycle, array $addons, ?string $couponCode = null, ?string $accessCode = null): RedirectResponse
    {
        $baseCol = $cycle === 'annual' ? 'stripe_price_annual_id' : 'stripe_price_monthly_id';
        $lineItems = $this->checkout->lineItems($plan, $cycle, $addons);

        // No Stripe price in this Stripe mode (Pando's go-live bug: billing:sync-stripe not run in
        // live mode). Never a silent Free workspace (U15-14, case B).
        if (! $plan->{$baseCol} || empty($lineItems)) {
            return $this->checkoutFailed($request, $tenant, $plan, $cycle, CheckoutFailed::NO_PRICE,
                "The {$plan->name} plan has no Stripe {$cycle} price in this Stripe mode, so Checkout could not start.");
        }

        try {
            $coToken = Str::random(40);
            Cache::put($this->checkoutCacheKey($tenant), $coToken, now()->addHour());

            $success = route('signup.checkout.success', ['tenant' => $tenant->getKey()]).'?t='.$coToken.'&session_id={CHECKOUT_SESSION_ID}';
            $cancel = route('signup.checkout.cancel', ['tenant' => $tenant->getKey()]).'?t='.$coToken;

            // A coupon entered in the wizard is pre-applied — but only if it is still
            // redeemable now (it may have been used up between signup and verify). If not,
            // fall back to manual entry so the paid checkout still proceeds rather than
            // throwing (Stripe forbids combining discounts + allow_promotion_codes).
            $coupon = $couponCode
                ? \Apex\Landlord\Core\Models\Coupon::where('code', $couponCode)->where('is_active', true)->whereNotNull('stripe_promotion_code_id')->first()
                : null;
            $promoId = ($coupon && app(StripeSync::class)->couponRedeemable($coupon)) ? $coupon->stripe_promotion_code_id : null;

            $session = $this->checkout->createSession($tenant, $lineItems, $success, $cancel, [
                // access_code carried so checkoutSuccess can consume it on payment (update03).
                'metadata' => array_filter(['access_code' => $accessCode]),
                'promotion_code_id' => $promoId,
            ]);
        } catch (\Throwable $e) {
            report($e);

            // U15-14, case C.
            return $this->checkoutFailed($request, $tenant, $plan, $cycle, CheckoutFailed::SESSION_ERROR,
                'Stripe refused to create the Checkout session: '.$e->getMessage());
        }

        return redirect()->away($session->url);
    }

    // Returned from a successful Stripe Checkout: confirm payment, upgrade the tenant
    // to the paid plan, re-mirror its snapshot, then log the owner in.
    public function checkoutSuccess(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless(Cache::pull($this->checkoutCacheKey($tenant)) === $request->query('t'), 403);

        try {
            // finalize() confirms payment + mirrors the subscription into Cashier's tables NOW
            // (rather than waiting for the customer.subscription.created webhook), so billing
            // shows immediately and dev works without `stripe listen`.
            $res = $this->checkout->finalize($tenant, (string) $request->query('session_id'));
            if (! $res) {
                CheckoutFailed::dispatch($tenant, CheckoutFailed::NOT_CONFIRMED,
                    'The customer returned from Checkout but the session is not paid/complete.');
            }
            if ($res) {
                $stripeSub = $res['subscription'];
                $priceIds = array_map(fn ($i) => $i->price->id, $stripeSub->items->data);
                $plan = Plan::where(fn ($q) => $q->whereIn('stripe_price_monthly_id', $priceIds)->orWhereIn('stripe_price_annual_id', $priceIds))->first();
                if (! $plan) {
                    CheckoutFailed::dispatch($tenant, CheckoutFailed::PLAN_UNRESOLVED,
                        'Paid subscription '.$stripeSub->id.' has prices '.implode(', ', $priceIds).' that match no plan.');
                }
                if ($plan) {
                    $tenant->update(['plan_id' => $plan->id]);
                    // update07 — notify operators the paid plan is now active (post-payment).
                    app(OperatorNotifier::class)->changed($tenant, 'Upgraded', 'Plan → '.$plan->name, $tenant->billing_email);
                }

                // update03 — consume the private access code now that payment is confirmed
                // (single-use; "no money, no service"). Idempotent — skip if already used.
                $accessCode = $res['session']->metadata['access_code'] ?? null;
                if ($accessCode && ($code = PlanAccessCode::where('code', $accessCode)->first()) && $code->isRedeemable()) {
                    $code->update(['used_at' => now(), 'used_by_tenant_id' => $tenant->getKey()]);
                }
            }
        } catch (\Throwable $e) {
            report($e);
            CheckoutFailed::dispatch($tenant, CheckoutFailed::FINALIZE_ERROR, 'Recording the paid subscription failed: '.$e->getMessage());
        }

        $this->snapshots->sync($tenant);
        $this->storagePool->checkAndAlert(); // purchased storage (incl. overage) now reserved

        return $this->autoLogin($request, $tenant, $this->provisioner->ownerId($tenant, $tenant->billing_email));
    }

    // Returned from an abandoned Stripe Checkout: the workspace already exists on the
    // Free plan, so just log the owner in (they can upgrade later from billing).
    public function checkoutCancel(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless(Cache::pull($this->checkoutCacheKey($tenant)) === $request->query('t'), 403);

        return $this->autoLogin($request, $tenant, $this->provisioner->ownerId($tenant, $tenant->billing_email));
    }

    private function checkoutCacheKey(Tenant $tenant): string
    {
        return 'signup_checkout_'.$tenant->getKey();
    }

    // Log the owner straight into their new subdomain via a one-time impersonation
    // token (same mechanism as operator impersonation) and open the dashboard.
    /**
     * A customer who chose to pay is not on their plan: make it loud (CheckoutFailed → log +
     * operator email) and land them on their Billing page, which tells them so (U15-14).
     */
    private function checkoutFailed(Request $request, Tenant $tenant, Plan $plan, string $cycle, string $reason, string $detail): RedirectResponse
    {
        CheckoutFailed::dispatch($tenant, $reason, $detail, $plan->name, $cycle);

        return $this->autoLogin($request, $tenant, $this->provisioner->ownerId($tenant, $tenant->billing_email), '/billing?checkout=failed');
    }

    private function autoLogin(Request $request, $tenant, ?int $ownerId, ?string $landing = null): RedirectResponse
    {
        $label = optional($tenant->domains->first())->domain;
        if (! $ownerId || ! $label) {
            return redirect()->route('signup')
                ->with('error', 'Your workspace is ready — please sign in to continue.');
        }

        $token = tenancy()->impersonate($tenant, $ownerId, $landing ?? (string) config('landlord.impersonation.redirect', '/dashboard'), 'web');
        $url = $request->getScheme().'://'.$label.'.'.$request->getHttpHost().'/impersonate/'.$token->token;

        return redirect()->away($url);
    }

    // Published, self-serve plans for the signup cards (prices + add-on capacity for E1b).
    private function plansPayload(): array
    {
        return Plan::with('features', 'resources')
            ->where('is_published', true)
            ->where('is_custom', false) // Enterprise/contact-sales plans aren't self-serve
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Plan $p) => $this->planPayload($p))
            ->all();
    }

    // One plan mapped for the signup wizard (also used by resolveCode for a coded plan).
    private function planPayload(Plan $p): array
    {
        return [
            'id' => $p->id,
            'slug' => $p->slug,
            'name' => $p->name,
            'description' => $p->description,
            'is_free' => $p->is_free,
            'is_popular' => $p->is_popular,
            'price_monthly' => (float) $p->base_price_monthly,
            'price_annual' => (float) $p->base_price_annual,
            'features' => $p->features->map(fn ($f) => [
                'key' => $f->key,
                'label' => $f->label,
                'value' => $f->pivot->value,
                'type' => $f->type,
                'unit' => $f->unit,
            ]),
            'resources' => $p->resources->map(function ($r) {
                $tiers = json_decode($r->pivot->tiers ?? '[]', true) ?: [];
                if (empty($tiers)) {
                    return null; // plan doesn't offer this resource → not shown at checkout
                }

                return [
                    'key' => $r->key,
                    'label' => $r->label,
                    'unit' => $r->unit,
                    'addonable' => (bool) $r->pivot->stripe_price_monthly_id,
                    // Graduated tiers (monthly unit prices) so the wizard prices exactly
                    // as Stripe bills (annual unit = monthly × 12). included = leading @€0
                    // band (free floor); cap = top tier (purchase max).
                    'included' => GraduatedPricing::included($tiers),
                    'cap' => GraduatedPricing::cap($tiers),
                    'tiers' => $tiers,
                ];
            })->filter()->values(),
        ];
    }
}
