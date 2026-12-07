<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Landlord\Core\Models\Feature;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validation for catalogue feature definitions (CLAUDE.md §6.5).
class StoreFeatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // central console behind the operator auth guard
    }

    /**
     * The portable rules: plain strings only, so the browser (ApexForm) checks exactly what the
     * server checks. Server-only rules (`unique`) are added in rules() and reach the browser
     * through Precognition (D19).
     */
    protected static function baseRules(): array
    {
        return [
            'key' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/'],
            'label' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', 'in:'.implode(',', Feature::TYPES)],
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
        return Rule::unique(Feature::class, 'key')->whereNull('deleted_at');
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
