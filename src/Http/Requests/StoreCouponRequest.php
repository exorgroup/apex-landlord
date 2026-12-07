<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Coupon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validation for coupons (CLAUDE.md §6.5). Amount discounts are entered in euros
// and stored as cents (Stripe). Coupons are create-only (Stripe immutable).
class StoreCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = ['code' => strtoupper(trim((string) $this->input('code')))];

        // Null the discount field that doesn't apply, so the form's default 0 on the
        // unused field doesn't trip min:1 (the modal always posts both fields).
        if ($this->input('discount_type') === 'amount') {
            $merge['percent_off'] = null;
            $merge['amount_off'] = $this->filled('amount_off') ? (int) round(((float) $this->input('amount_off')) * 100) : null;
        } else {
            $merge['amount_off'] = null;
        }

        $this->merge($merge);
    }

    protected function codeRule(): array
    {
        return ['required', 'string', 'max:64', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/', Rule::unique(Coupon::class, 'code')->whereNull('deleted_at')];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => $this->codeRule(),
            'discount_type' => ['required', Rule::in(['percent', 'amount'])],
            'percent_off' => ['required_if:discount_type,percent', 'nullable', 'numeric', 'min:1', 'max:100'],
            'amount_off' => ['required_if:discount_type,amount', 'nullable', 'integer', 'min:1'],
            'duration' => ['required', Rule::in(['once', 'repeating', 'forever'])],
            'duration_in_months' => ['required_if:duration,repeating', 'nullable', 'integer', 'min:1'],
            'max_redemptions' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['boolean'],
            // Optional expiry + restrict to specific plans (empty = all).
            'expires_at' => ['nullable', 'date', 'after:today'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', Rule::exists(Plan::class, 'id')->whereNull('deleted_at')],
        ];
    }

    /**
     * The form's rules for the browser (ApexForm), in the FORM's units: the operator types a euro
     * amount and any letter case, which prepareForValidation() turns into cents and upper case
     * before the server rules above run. So these cannot be derived from rules(); they describe
     * the same constraints as the operator sees them. Conditional ones (percent vs amount, months
     * for repeating) are plain `required` because the screen only shows the field that applies.
     * Server-only checks (unique code, plans exist, expiry after today) reach the browser through
     * Precognition (D19).
     */
    public static function clientRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:64|regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/',
            'discount_type' => 'required|in:percent,amount',
            'percent_off' => 'required|numeric|min:1|max:100',
            'amount_off' => 'required|numeric|min:0.01',
            'duration' => 'required|in:once,repeating,forever',
            'duration_in_months' => 'required|integer|min:1',
            'max_redemptions' => 'integer|min:1',
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => 'Uppercase letters, numbers, dashes and underscores; must start with a letter or number.'];
    }
}
