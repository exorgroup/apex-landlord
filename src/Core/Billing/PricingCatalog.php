<?php

namespace Apex\Landlord\Core\Billing;

use Apex\Landlord\Core\Models\Feature;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Resource;
use Illuminate\Support\Facades\Cache;

// Single source of truth for PUBLIC pricing (the marketing site + the legacy Inertia
// landing both read this). Derives cards straight from the editable plan catalogue so
// the marketing price can never drift from what the landlord publishes. Cached briefly;
// bust with PricingCatalog::flush() when plans/features change.
class PricingCatalog
{
    private const CACHE_KEY = 'public.pricing.catalog.v1';

    // Published plans as pricing cards. Resources (sorted sort_order→label) carry their
    // graduated schedule so a card can show "N included, from €X" + a displays calculator;
    // features carry type/value so numeric ones render as a value, not a ✓/✗.
    public static function plans(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), function () {
            $featureDefs = Feature::where('globally_enabled', true)
                ->orderBy('sort_order')->orderBy('label')
                ->get(['id', 'key', 'label', 'type', 'unit']);
            $resourceDefs = Resource::orderBy('sort_order')->orderBy('label')
                ->get(['id', 'key', 'label', 'unit']);

            return Plan::with(['features', 'resources'])
                // Public pricing = published self-serve tiers (non-custom) + generic Enterprise
                // "contact sales" tiles (custom plans WITHOUT access codes). A custom plan that
                // has access codes is link-only (update03) and is NEVER listed publicly.
                ->where(function ($q) {
                    $q->where(fn ($w) => $w->where('is_published', true)->where('is_custom', false))
                        ->orWhere(fn ($w) => $w->where('is_published', true)->where('is_custom', true)->whereDoesntHave('accessCodes'));
                })
                ->orderBy('sort_order')
                ->get()
                ->map(function (Plan $plan) use ($featureDefs, $resourceDefs) {
                    $planFeatureValues = $plan->features->mapWithKeys(fn (Feature $f) => [$f->key => $f->pivot->value]);

                    $resources = $resourceDefs->map(function (Resource $def) use ($plan) {
                        $pivot = $plan->resources->firstWhere('key', $def->key);
                        $tiers = $pivot ? (json_decode($pivot->pivot->tiers ?? '[]', true) ?: []) : [];
                        if (empty($tiers)) {
                            return null; // plan doesn't offer this resource → hide it
                        }

                        return [
                            'key' => $def->key,
                            'label' => $def->label,
                            'unit' => $def->unit,
                            'included' => GraduatedPricing::included($tiers), // null = unlimited free
                            'cap' => GraduatedPricing::cap($tiers),
                            'tiers' => $tiers,                                 // drives the card calculator
                        ];
                    })->filter()->values()->all();

                    $feats = $featureDefs->map(function (Feature $f) use ($planFeatureValues) {
                        $val = $planFeatureValues[$f->key] ?? null;

                        return [
                            'key' => $f->key,
                            'label' => $f->label,
                            'type' => $f->type,
                            'unit' => $f->unit,
                            'on' => $val !== null,
                            'value' => $f->type === 'number' && $val !== null ? 0 + $val : null,
                        ];
                    })->values()->all();

                    return [
                        'id' => $plan->id,
                        'slug' => $plan->slug,
                        'name' => $plan->name,
                        'desc' => $plan->description,
                        'free' => (bool) $plan->is_free,
                        'popular' => (bool) $plan->is_popular,
                        'custom' => (bool) $plan->is_custom,
                        'monthly' => (float) $plan->base_price_monthly,
                        'annual' => (float) $plan->base_price_annual,
                        'cta' => $plan->is_free ? 'Start free' : 'Choose '.$plan->name,
                        'resources' => $resources,
                        'feats' => $feats,
                    ];
                })->all();
        });
    }

    // The full feature catalogue (labels), for the compare table's row headers.
    public static function featureLabels(): array
    {
        return Feature::where('globally_enabled', true)
            ->orderBy('sort_order')->orderBy('label')
            ->pluck('label', 'key')->all();
    }

    // Row-by-row comparison matrix for the pricing page: resource rows (included/cap per
    // plan) + feature rows (on/off/value per plan), aligned across all plans by key.
    public static function compareMatrix(): array
    {
        $plans = self::plans();

        // Master, ordered key→label lists (union across plans; plans share the same order).
        $resourceKeys = [];
        $featureKeys = [];
        foreach ($plans as $p) {
            foreach ($p['resources'] as $r) {
                $resourceKeys[$r['key']] = $r['label'];
            }
            foreach ($p['feats'] as $f) {
                $featureKeys[$f['key']] = $f['label'];
            }
        }

        $resourceRows = [];
        foreach ($resourceKeys as $key => $label) {
            $cells = array_map(function ($p) use ($key) {
                $r = collect($p['resources'])->firstWhere('key', $key);

                return $r ? ['included' => $r['included'], 'cap' => $r['cap'], 'unit' => $r['unit']] : null;
            }, $plans);
            $resourceRows[] = ['label' => $label, 'cells' => $cells];
        }

        $featureRows = [];
        foreach ($featureKeys as $key => $label) {
            $cells = array_map(function ($p) use ($key) {
                $f = collect($p['feats'])->firstWhere('key', $key);

                return $f ? ['on' => $f['on'], 'value' => $f['value'], 'unit' => $f['unit']] : ['on' => false, 'value' => null, 'unit' => null];
            }, $plans);
            $featureRows[] = ['label' => $label, 'cells' => $cells];
        }

        return compact('plans', 'resourceRows', 'featureRows');
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
