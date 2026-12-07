<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Coupon;
use Apex\Landlord\Core\Models\PendingSignup;
use Apex\Landlord\Core\Billing\GraduatedPricing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

// Validation for public self-serve signup (Phase E, CLAUDE.md §6.5). The subdomain
// is the tenant id, so it must be a valid DNS label, not reserved, and free across
// existing tenants, their domains, and in-flight (unexpired) pending signups.
class StoreSignupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // public route
    }

    /** The form's rules for the browser. The taken / reserved subdomain and the promo code are answered on submit. */
    public static function clientRules(): array
    {
        return [
            'company_name' => 'required|string|max:255',
            'subdomain' => 'required|string|min:3|max:30',
            'owner_name' => 'required|string|max:255',
            'owner_email' => 'required|string|email|max:255',
            'password' => 'required|string|min:8',
            'password_confirmation' => 'required|same:password',
        ];
    }

    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:255'],
            'subdomain' => [
                'required', 'string', 'min:3', 'max:30',
                'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/',
                Rule::notIn($this->reserved()),
                Rule::unique('tenants', 'id'),
                Rule::unique('domains', 'domain'),
                function (string $attribute, mixed $value, \Closure $fail) {
                    $pending = PendingSignup::where('subdomain', $value)
                        ->whereNull('verified_at')
                        ->where('expires_at', '>', now())
                        ->exists();
                    if ($pending) {
                        $fail('That address is currently being registered. Please choose another.');
                    }
                },
            ],
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
            // Any published plan is selectable here; a CUSTOM (private) plan additionally
            // needs a valid access code — enforced in withValidator (update03).
            'plan_id' => ['required', Rule::exists(Plan::class, 'id')->where('is_published', true)->whereNull('deleted_at')],
            'access_code' => ['nullable', 'string', 'size:10'],
            'cycle' => ['required', Rule::in(['monthly', 'annual'])],
            // update05 — the Terms must be accepted to sign up (server source of truth).
            'terms_accepted' => ['accepted'],
            'addons' => ['array'],
            'addons.*' => ['integer', 'min:0'],
            // Optional promo code — validated against an active, unexpired coupon.
            'coupon_code' => ['nullable', 'string', 'max:64', function (string $attribute, mixed $value, \Closure $fail) {
                $coupon = Coupon::where('code', strtoupper(trim((string) $value)))->where('is_active', true)->whereNotNull('stripe_promotion_code_id')->first();
                if (! $coupon) {
                    $fail('That promo code is invalid or inactive.');

                    return;
                }
                if ($coupon->expires_at && $coupon->expires_at->isPast()) {
                    $fail('That promo code has expired.');

                    return;
                }
                // Live Stripe check — reject a used-up/expired code here so the buyer
                // fixes it on the form, instead of it failing later at Checkout.
                if (! app(\Apex\Landlord\Core\Billing\StripeSync::class)->couponRedeemable($coupon)) {
                    $fail('That promo code is no longer available — it may be fully redeemed or expired.');
                }
            }],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('coupon_code')) {
            $this->merge(['coupon_code' => strtoupper(trim((string) $this->input('coupon_code')))]);
        }
    }

    // Cap each chosen quantity at the plan's top tier (update01.md §4.7) — mirrors the
    // wizard's client-side cap so a crafted request can't exceed the purchase ceiling.
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $plan = Plan::with('resources')->find($this->input('plan_id'));
            if (! $plan) {
                return;
            }

            // update03 — a private (custom) plan may only be chosen with a valid, redeemable
            // access code bound to the same email and this plan. Otherwise reject.
            if ($plan->is_custom) {
                $code = \Apex\Landlord\Core\Models\PlanAccessCode::where('code', $this->input('access_code'))->first();
                $valid = $code && $code->isRedeemable()
                    && (int) $code->plan_id === (int) $plan->id
                    && $code->matchesEmail($this->input('owner_email'));
                if (! $valid) {
                    $v->errors()->add('plan_id', 'This plan requires a valid invitation.');
                }
            }

            foreach ((array) $this->input('addons', []) as $key => $qty) {
                $r = $plan->resources->firstWhere('key', $key);
                if (! $r) {
                    continue;
                }
                $cap = GraduatedPricing::cap(json_decode($r->pivot->tiers ?? '[]', true) ?: []);
                if ($cap !== null && (int) $qty > $cap) {
                    $v->errors()->add("addons.{$key}", "Maximum {$cap} for this plan.");
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'subdomain.regex' => 'Use lowercase letters, numbers and hyphens (must start and end with a letter or number).',
            'subdomain.not_in' => 'That address is reserved. Please choose another.',
            'subdomain.unique' => 'That address is already taken. Please choose another.',
            'terms_accepted.accepted' => 'You must accept the Terms & Conditions to continue.',
        ];
    }

    // Labels we never let a tenant claim — infrastructure names + the central hosts.
    protected function reserved(): array
    {
        $centralLabels = collect(config('tenancy.central_domains', []))
            ->map(fn ($d) => Str::before($d, '.'))
            ->all();

        return array_merge([
            'www', 'api', 'app', 'admin', 'mail', 'central', 'dashboard', 'login',
            'signup', 'register', 'billing', 'stripe', 'help', 'support', 'status',
            'assets', 'cdn', 'static', 'public', 'webhook', 'webhooks',
        ], $centralLabels);
    }
}
