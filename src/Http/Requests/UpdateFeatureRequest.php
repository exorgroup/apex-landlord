<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Landlord\Core\Models\Feature;
use Illuminate\Validation\Rule;

class UpdateFeatureRequest extends StoreFeatureRequest
{
    protected function uniqueKey(): \Illuminate\Validation\Rules\Unique
    {
        return parent::uniqueKey()->ignore($this->route('feature')?->id);
    }
}
