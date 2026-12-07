<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Landlord\Core\Models\Plan;
use Illuminate\Validation\Rule;

// Same rules as Store, but the slug uniqueness ignores this plan (CRUD-PATTERN §3).
class UpdatePlanRequest extends StorePlanRequest
{
    protected function slugRule(): array
    {
        return [
            'required', 'string', 'max:255', 'alpha_dash',
            Rule::unique(Plan::class, 'slug')->whereNull('deleted_at')->ignore($this->route('plan')?->id),
        ];
    }
}
