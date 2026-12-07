<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Autentica\Core\Models\Group;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Create a landlord operator. No password field: a set-password email is sent. Email unique
 * among the host's (live) users; at least one apex-autentica group. The profile fields mirror
 * APEX Pando's user form; the photo is an uploaded image (cropped square in the browser).
 */
class StoreUserRequest extends FormRequest
{
    /** Largest photo accepted, in kilobytes. */
    public const AVATAR_MAX_KB = 4096;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', $this->uniqueEmail()],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'comments' => ['nullable', 'string', 'max:5000'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::AVATAR_MAX_KB],
            'avatar_removed' => ['nullable', 'boolean'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => ['string', Rule::exists(Group::class, 'name')],
        ];
    }

    /** The form's rules for the browser; the unique email reaches it through Precognition. */
    public static function clientRules(): array
    {
        return [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'comments' => 'nullable|string|max:5000',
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
