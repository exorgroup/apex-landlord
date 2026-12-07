<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Landlord\Core\Models\Coupon;
use Illuminate\Validation\Rule;

// Coupon edit (MULTITENANCY.md §4.1). Editing immutable fields recreates the Stripe
// Coupon/Promotion Code (StripeSync::syncCoupon); existing applied discounts are
// grandfathered. Code uniqueness ignores the coupon being edited.
class UpdateCouponRequest extends StoreCouponRequest
{
    protected function codeRule(): array
    {
        return [
            'required', 'string', 'max:64', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
            Rule::unique(Coupon::class, 'code')->whereNull('deleted_at')->ignore($this->route('coupon')?->id),
        ];
    }
}
