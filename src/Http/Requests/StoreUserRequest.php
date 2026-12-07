<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Autentica\Core\Models\Group;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Create a landlord operator. No password field: a set-password email is sent. Email unique
 * among the host's (live) users; at least one apex-autentica group.
 */
class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', $this->uniqueEmail()],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => ['string', Rule::exists(Group::class, 'name')],
        ];
    }

    /** The form's rules for the browser; the unique email reaches it through Precognition. */
    public static function clientRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255',
            'groups' => 'required|array|min:1',
        ];
    }

    protected function uniqueEmail(): Unique
    {
        $model = config('auth.providers.users.model');
        $rule = Rule::unique($model, 'email');

        return in_array(SoftDeletes::class, class_uses_recursive($model), true) ? $rule->whereNull('deleted_at') : $rule;
    }
}
