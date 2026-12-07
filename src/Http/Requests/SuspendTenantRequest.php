<?php

namespace Apex\Landlord\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Suspend a tenant: a category and the reason the owner is emailed. */
class SuspendTenantRequest extends FormRequest
{
    public const CATEGORIES = ['Billing', 'Limits', 'Legal', 'Abuse', 'Other'];

    public function authorize(): bool
    {
        return true; // landlord.gate: landlord_tenants / suspend
    }

    public function rules(): array
    {
        return [
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public static function clientRules(): array
    {
        return ['category' => 'required', 'reason' => 'required|string|max:1000'];
    }
}
