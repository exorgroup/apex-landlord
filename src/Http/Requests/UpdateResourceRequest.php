<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Landlord\Core\Models\Resource;
use Illuminate\Validation\Rule;

class UpdateResourceRequest extends StoreResourceRequest
{
    protected function uniqueKey(): \Illuminate\Validation\Rules\Unique
    {
        return parent::uniqueKey()->ignore($this->route('resource')?->id);
    }
}
