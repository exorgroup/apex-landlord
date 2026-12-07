<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Feature;
use Apex\Landlord\Core\Models\Resource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Source-of-truth validation for plans (CLAUDE.md §6.5). Features/resources are
// validated against the live catalogue (MULTITENANCY.md §3.0) — product-agnostic.
class StorePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // central console behind the operator auth guard
    }

    // Normalize: keep only catalogue keys, coerce feature values by type, clean
    // resource rows, and force a Free plan to €0.
    protected function prepareForValidation(): void
    {
        $types = Feature::pluck('type', 'key'); // key => boolean|number
        $features = [];
        foreach ((array) $this->input('features', []) as $key => $value) {
            if (! isset($types[$key])) {
                continue;
            }
            $features[$key] = $types[$key] === 'number'
                ? ($value === '' || $value === null ? null : $value)
                : (bool) $value;
        }

        $resourceKeys = Resource::pluck('key')->flip();
        $resources = [];
        foreach ((array) $this->input('resources', []) as $key => $cfg) {
            if (! isset($resourceKeys[$key]) || ! is_array($cfg)) {
                continue;
            }
            $resources[$key] = [
                'tiers' => array_values(array_map(fn ($t) => [
                    'up_to' => ($t['up_to'] ?? null) === '' ? null : ($t['up_to'] ?? null),
                    'unit_price' => $t['unit_price'] ?? null,
                ], is_array($cfg['tiers'] ?? null) ? $cfg['tiers'] : [])),
            ];
        }

        $merge = ['features' => $features, 'resources' => $resources];
        // Only a Free plan is forced to €0. A custom (enterprise) plan may carry a real
        // monthly/annual price; €0 on a custom plan means "contact sales" (no price shown).
        if ($this->boolean('is_free')) {
            $merge['base_price_monthly'] = 0;
            $merge['base_price_annual'] = 0;
        }
        $this->merge($merge);
    }

    protected function slugRule(): array
    {
        return ['required', 'string', 'max:255', 'alpha_dash', Rule::unique(Plan::class, 'slug')->whereNull('deleted_at')];
    }

    /** The form's rules for the browser (the unique slug and the tier order reach it through Precognition). */
    public static function clientRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|alpha_dash',
            'description' => 'nullable|string|max:1000',
            'base_price_monthly' => 'required|numeric|min:0',
            'base_price_annual' => 'required|numeric|min:0',
            'sort_order' => 'integer|min:0',
        ];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => $this->slugRule(),
            'description' => ['nullable', 'string', 'max:1000'],

            'is_free' => ['boolean'],
            'is_published' => ['boolean'],
            'is_popular' => ['boolean'],
            'is_custom' => ['boolean'],

            'base_price_monthly' => ['required', 'numeric', 'min:0'],
            'base_price_annual' => ['required', 'numeric', 'min:0'],
            'sort_order' => ['integer', 'min:0'],

            // Entitlements (keys already filtered to the catalogue in prepareForValidation).
            'features' => ['array'],
            'features.*' => ['nullable'],

            'resources' => ['array'],
            'resources.*.tiers' => ['array'],
            'resources.*.tiers.*.up_to' => ['nullable', 'integer', 'min:1'],
            'resources.*.tiers.*.unit_price' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if (! $this->boolean('is_free') && ! $this->boolean('is_custom')
                && (float) $this->input('base_price_monthly') === 0.0
                && (float) $this->input('base_price_annual') === 0.0) {
                $v->errors()->add('base_price_monthly', 'A paid plan needs a monthly or annual price (or mark it Free).');
            }

            // Numeric features must be numeric & non-negative.
            $types = Feature::pluck('type', 'key');
            foreach ((array) $this->input('features', []) as $key => $value) {
                if (($types[$key] ?? null) === 'number' && $value !== null && (! is_numeric($value) || $value < 0)) {
                    $v->errors()->add("features.{$key}", 'Must be a number ≥ 0.');
                }
            }

            // Pricing tiers (update01.md §4.5): ≥1 per resource, up_to strictly ascending,
            // and only the last tier may be blank (the ∞ "and above" top band).
            foreach ((array) $this->input('resources', []) as $key => $cfg) {
                $tiers = is_array($cfg['tiers'] ?? null) ? array_values($cfg['tiers']) : [];
                if (count($tiers) === 0) {
                    continue; // no tiers = resource not offered on this plan (allowed)
                }
                $last = array_key_last($tiers);
                $prev = 0;
                foreach ($tiers as $i => $t) {
                    $up = $t['up_to'] ?? null;
                    if ($up === null || $up === '') {
                        if ($i !== $last) {
                            $v->errors()->add("resources.{$key}.tiers.{$i}.up_to", 'Only the top (last) tier may be left blank.');
                        }

                        continue;
                    }
                    if ((int) $up <= $prev) {
                        $v->errors()->add("resources.{$key}.tiers.{$i}.up_to", 'Each tier’s “up to” must be greater than the previous tier.');
                    }
                    $prev = (int) $up;
                }
            }
        });
    }
}
