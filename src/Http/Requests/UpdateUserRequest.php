<?php

namespace Apex\Landlord\Http\Requests;

/**
 * Edit a landlord operator: profile, email and groups. Email unique ignoring this operator.
 * The password is not changed here (they set their own).
 */
class UpdateUserRequest extends StoreUserRequest
{
    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email', 'max:255', $this->uniqueEmail()->ignore($this->route('user'))]] + parent::rules();
    }
}
