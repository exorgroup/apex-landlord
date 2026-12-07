<?php

namespace Apex\Landlord\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A tenant's billing details: the country Stripe Tax works VAT out from, and an optional EU VAT
 * number (a valid one makes a business reverse-charged). Who may change them is checked in the
 * controller (BillingAccess::canManage).
 */
class UpdateBillingDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'country' => ['required', 'string', 'size:2'],
            'vat_number' => ['nullable', 'string', 'max:32'],
        ];
    }

    public static function clientRules(): array
    {
        return ['country' => 'required|string|size:2', 'vat_number' => 'nullable|string|max:32'];
    }
}
