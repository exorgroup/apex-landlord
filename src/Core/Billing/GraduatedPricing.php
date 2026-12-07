<?php

namespace Apex\Landlord\Core\Billing;

// Graduated (bracket) pricing over a resource's tier schedule (update01.md §4.2). One
// canonical implementation used by billing, checkout, the pricing card and enforcement
// so the displayed total always equals what Stripe bills (Stripe uses tiers_mode=graduated).
//
// A tier is ['up_to' => int|null, 'unit_price' => float]; the last tier's up_to may be
// null (= ∞, "and above"). Tiers are cumulative like tax brackets: "up_to 2 @ €0, up_to
// 5 @ €10" means units 1–2 cost €0 each and units 3–5 cost €10 each.
class GraduatedPricing
{
    // Ascending by up_to, with null (∞) always last.
    private static function sorted(array $tiers): array
    {
        usort($tiers, function ($a, $b) {
            $au = $a['up_to'] ?? null;
            $bu = $b['up_to'] ?? null;
            if ($au === null) {
                return 1;
            }
            if ($bu === null) {
                return -1;
            }

            return $au <=> $bu;
        });

        return array_values($tiers);
    }

    // Graduated price in CENTS for `qty` units (each unit billed in its own band).
    public static function price(array $tiers, int $qty): int
    {
        $cents = 0;
        $prev = 0;
        foreach (self::sorted($tiers) as $t) {
            if ($qty <= $prev) {
                break;
            }
            $up = $t['up_to'] ?? null;               // null = ∞
            $ceil = $up === null ? $qty : min($qty, (int) $up);
            $units = max(0, $ceil - $prev);
            $cents += (int) round(((float) ($t['unit_price'] ?? 0)) * 100) * $units;
            $prev = $ceil;
            if ($up === null) {
                break;
            }
        }

        return $cents;
    }

    // Free included allowance = units covered by the leading @€0 tier(s). Null when the
    // whole schedule is free & unbounded (a single blank-up_to @€0 tier = unlimited free).
    public static function included(array $tiers): ?int
    {
        $inc = 0;
        foreach (self::sorted($tiers) as $t) {
            if ((float) ($t['unit_price'] ?? 0) != 0.0) {
                break;
            }
            $up = $t['up_to'] ?? null;
            if ($up === null) {
                return null;                          // free & unlimited
            }
            $inc = (int) $up;
        }

        return $inc;
    }

    // Purchasable cap = the last tier's up_to; null = unlimited (blank top tier).
    public static function cap(array $tiers): ?int
    {
        $tiers = self::sorted($tiers);
        if (! $tiers) {
            return 0;
        }
        $up = end($tiers)['up_to'] ?? null;

        return $up === null ? null : (int) $up;
    }
}
