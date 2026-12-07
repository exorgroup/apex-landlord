<?php

namespace Apex\Landlord\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// update06 — self-serve resource changes (tenant Billing page). Owner-only. Shape
// validation only; the real guard (floor at used, plan cap, storage pool, addonable,
// re-check against central) lives in ResourceBilling::apply().
class UpdateResourcesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return \Apex\Landlord\Http\BillingAccess::canManage($this->user()); // billing owner
    }

    public function rules(): array
    {
        return [
            'targets' => ['required', 'array', 'min:1'],
            'targets.*' => ['integer', 'min:0'],
        ];
    }
}
