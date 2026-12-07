<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Landlord\Core\Models\Resource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validation for catalogue resource definitions (CLAUDE.md §6.5).
class StoreResourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** The portable rules (strings only): the browser checks exactly these (D19). */
    protected static function baseRules(): array
    {
        return [
            'key' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/'],
            'label' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'unit' => ['nullable', 'string', 'max:32'],
            'section' => ['nullable', 'string', 'max:64'],
            'sort_order' => ['integer', 'min:0'],
        ];
    }

    /** The base rules as pipe strings, for the page (ApexForm field `rules`). */
    public static function clientRules(): array
    {
        return array_map(fn (array $rules) => implode('|', $rules), static::baseRules());
    }

    protected function uniqueKey(): \Illuminate\Validation\Rules\Unique
    {
        return Rule::unique(Resource::class, 'key')->whereNull('deleted_at');
    }

    public function rules(): array
    {
        $rules = static::baseRules();
        $rules['key'][] = $this->uniqueKey();

        return $rules;
    }

    public function messages(): array
    {
        return ['key.regex' => 'Lowercase letters, numbers and underscores; must start with a letter.'];
    }
}
