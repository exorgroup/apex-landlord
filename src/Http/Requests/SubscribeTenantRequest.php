<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Landlord\Core\Models\Coupon;
use Apex\Landlord\Core\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Subscribe a tenant to a plan (or change its plan / quantities) from the console. The country
 * is what Stripe Tax computes VAT from; a VAT number makes an EU business reverse-charged.
 * Models, not table names, in the exists rules: the landlord's tables carry a prefix.
 */
class SubscribeTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // landlord.gate: landlord_tenants / bill
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', Rule::exists(Plan::class, 'id')->whereNull('deleted_at')],
            'cycle' => ['required', Rule::in(['monthly', 'annual'])],
            'addons' => ['array'],
            'addons.*' => ['integer', 'min:0'],
            'coupon_id' => ['nullable', Rule::exists(Coupon::class, 'id')->whereNull('deleted_at')],
            'country' => ['required', 'string', 'size:2'],
            'vat_number' => ['nullable', 'string', 'max:32'],
        ];
    }

    public static function clientRules(): array
    {
        return [
            'plan_id' => 'required',
            'cycle' => 'required',
            'country' => 'required|string|size:2',
            'vat_number' => 'nullable|string|max:32',
        ];
    }
}
