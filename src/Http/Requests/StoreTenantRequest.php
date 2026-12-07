<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Landlord\Core\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validation for operator-driven tenant provisioning (CLAUDE.md §6.5,
// MULTITENANCY.md §7). The subdomain becomes both the tenant id and its domain
// label, so it must be a valid DNS label and unique in both places.
class StoreTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // central console behind the auth (operator) guard
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'subdomain' => strtolower(trim((string) $this->input('subdomain'))),
        ]);
    }

    public function rules(): array
    {
        $reserved = array_merge(
            config('tenancy.central_domains', []),
            ['www', 'app', 'admin', 'api', 'mail', 'central', 'dashboard', 'login', 'logout'],
        );

        return [
            'company_name' => ['required', 'string', 'max:255'],
            'subdomain' => [
                'required', 'string', 'max:40',
                'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                Rule::notIn($reserved),
                Rule::unique('tenants', 'id'),
                Rule::unique('domains', 'domain'),
            ],
            'plan_id' => ['required', 'integer', Rule::exists(Plan::class, 'id')->whereNull('deleted_at')],
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'email', 'max:255'],
        ];
    }

    public static function clientRules(): array
    {
        return [
            'company_name' => 'required|string|max:255',
            'subdomain' => 'required|string|max:40',
            'plan_id' => 'required',
            'owner_name' => 'required|string|max:255',
            'owner_email' => 'required|email|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            'subdomain.regex' => 'Use lowercase letters, numbers and dashes only (no leading or trailing dash).',
            'subdomain.not_in' => 'That subdomain is reserved.',
            'subdomain.unique' => 'That subdomain is already taken.',
        ];
    }
}
