/**
 * Graduated pricing, as Stripe bills it and Core\Billing\GraduatedPricing computes it: each unit
 * is charged at the price of the bracket it falls in; a first bracket at 0 is the free allowance;
 * a blank `up_to` on the last bracket means unlimited. Monthly prices: annual = × 12.
 *
 *     graduatedPrice([{ up_to: 5, unit_price: 0 }, { up_to: null, unit_price: 4 }], 8)  // 12
 */
export function graduatedPrice(tiers, quantity) {
    if (!tiers?.length || quantity < 1) return 0;
    const sorted = [...tiers].sort((a, b) => (a.up_to ?? Infinity) - (b.up_to ?? Infinity));
    let total = 0;
    let previous = 0;
    for (const t of sorted) {
        if (quantity <= previous) break;
        const ceiling = t.up_to == null ? quantity : Math.min(quantity, t.up_to);
        total += (Number(t.unit_price) || 0) * Math.max(0, ceiling - previous);
        previous = ceiling;
        if (t.up_to == null) break;
    }

    return total;
}
