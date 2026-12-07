<?php

namespace Apex\Landlord\Core\Billing;

use Apex\Landlord\Core\Models\Plan;

// Computes a human-readable diff of a plan edit (MULTITENANCY.md §4.2) — prices,
// features (added/removed), resource bases, and add-on pricing — used to decide
// whether to offer migration and to populate the plan_changed email.
class PlanChange
{
    // Snapshot the priced/entitlement state BEFORE an edit, for later diffing.
    public function capture(Plan $plan): array
    {
        $plan->loadMissing('features', 'resources');

        return [
            'monthly' => (float) $plan->base_price_monthly,
            'annual' => (float) $plan->base_price_annual,
            // key => {label,type,value,unit} — value/type let us detect a number-feature change
            // (e.g. poll cadence 30 → 0), not just a feature being added/removed.
            'features' => $plan->features->mapWithKeys(fn ($f) => [$f->key => [
                'label' => $f->label, 'type' => $f->type, 'value' => $f->pivot->value, 'unit' => $f->unit,
            ]])->all(),
            'resources' => $plan->resources->mapWithKeys(fn ($r) => [$r->key => [
                'tiers' => json_decode($r->pivot->tiers ?? '[]', true) ?: [],
            ]])->all(),
        ];
    }

    // Human-readable change lines between a captured 'before' and the plan's current
    // (post-edit) state. Empty array = nothing subscriber-facing changed.
    public function diff(array $before, Plan $plan): array
    {
        $plan->loadMissing('features', 'resources');
        $money = fn ($n) => self::symbol().number_format((float) $n, 2);
        $changes = [];

        if ((float) $plan->base_price_monthly !== $before['monthly']) {
            $changes[] = 'Monthly price: '.$money($before['monthly']).' → '.$money($plan->base_price_monthly);
        }
        if ((float) $plan->base_price_annual !== $before['annual']) {
            $changes[] = 'Annual price: '.$money($before['annual']).' → '.$money($plan->base_price_annual);
        }

        $now = $plan->features->mapWithKeys(fn ($f) => [$f->key => [
            'label' => $f->label, 'type' => $f->type, 'value' => $f->pivot->value, 'unit' => $f->unit,
        ]])->all();
        $beforeFeatures = $before['features'];
        $label = fn (array $f) => $f['label'];

        $added = array_diff_key($now, $beforeFeatures);
        $removed = array_diff_key($beforeFeatures, $now);
        if ($added) {
            $changes[] = 'Added: '.implode(', ', array_map($label, $added));
        }
        if ($removed) {
            $changes[] = 'Removed: '.implode(', ', array_map($label, $removed));
        }
        // Value change on a feature kept across the edit — number features (e.g. poll cadence). This
        // is what makes a cadence-only edit offer migration, matching every other subscriber-facing change.
        foreach ($now as $key => $f) {
            $b = $beforeFeatures[$key] ?? null;
            if ($b === null || $f['type'] !== 'number' || (string) $f['value'] === (string) $b['value']) {
                continue;
            }
            $unit = $f['unit'] ? ' '.$f['unit'] : '';
            $changes[] = $f['label'].': '.$b['value'].$unit.' → '.$f['value'].$unit;
        }

        foreach ($plan->resources as $r) {
            $b = $before['resources'][$r->key] ?? null;
            if (! $b) {
                $changes[] = $r->label.' added';

                continue;
            }
            $newTiers = json_decode($r->pivot->tiers ?? '[]', true) ?: [];
            if (json_encode($newTiers) !== json_encode($b['tiers'] ?? [])) {
                $changes[] = $r->label.' pricing: '.$this->fmtTiers($b['tiers'] ?? []).' → '.$this->fmtTiers($newTiers);
            }
        }

        return $changes;
    }

    // "€4.00 (≤25) / €3.00+" — tier unit prices with their upper bounds.
    private function fmtTiers(array $tiers): string
    {
        if (empty($tiers)) {
            return '—';
        }

        return implode(' / ', array_map(
            fn ($t) => self::symbol().number_format((float) ($t['unit_price'] ?? 0), 2).(($t['up_to'] ?? null) ? ' (≤'.$t['up_to'].')' : '+'),
            $tiers,
        ));
    }

    private static function symbol(): string
    {
        return (string) config('landlord.currency.symbol', '€');
    }

    // True if any change in $changes affects pricing (so subscriptions need migrating).
    public function affectsPrice(array $changes): bool
    {
        foreach ($changes as $c) {
            if (str_contains($c, 'price') || str_contains($c, 'pricing')) {
                return true;
            }
        }

        return false;
    }
}
