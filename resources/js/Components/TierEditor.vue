<script setup>
/**
 * A resource's graduated pricing on a plan: rows of "up to N at price P each". Each bracket is
 * charged at its own price (graduated, not volume). A first row at 0 is the free allowance; a
 * blank "up to" on the LAST row means unlimited above, a number there is a hard cap. No rows =
 * the plan does not offer the resource.
 *
 * Rendered through ApexForm's `field-<key>` slot (ApexForm has no repeating-rows field), so it
 * takes the slot's value / update / error, and the per-row server errors by path.
 */
import { computed } from 'vue';

const props = defineProps({
    modelValue: { type: Array, default: () => [] },     // [{ up_to: number|null, unit_price: number }]
    label: { type: String, required: true },
    unit: { type: String, default: '' },
    currency: { type: String, default: 'EUR' },
    symbol: { type: String, default: '€' },
    errors: { type: Object, default: () => ({}) },      // { '0.up_to': '…', '1.unit_price': '…' }
    readonly: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue', 'blur']);

const tiers = computed(() => props.modelValue ?? []);

function change(i, key, value) {
    const next = tiers.value.map((t) => ({ ...t }));
    next[i][key] = value === '' || value === undefined ? null : value;
    emit('update:modelValue', next);
}

function add() {
    const last = tiers.value[tiers.value.length - 1];
    /* A new top row: the old top row needs a bound now, so suggest one above the row before it. */
    const next = tiers.value.map((t) => ({ ...t }));
    if (last && last.up_to == null) next[next.length - 1].up_to = (next[next.length - 2]?.up_to ?? 0) + 10;
    next.push({ up_to: null, unit_price: 0 });
    emit('update:modelValue', next);
}

function remove(i) {
    emit('update:modelValue', tiers.value.filter((_, j) => j !== i));
}

const money = (n) => `${props.symbol}${Number(n ?? 0).toFixed(2)}`;
const units = computed(() => props.unit || 'units');

/* The rows in words, so the operator can check what a customer will pay. */
const summary = computed(() => {
    let from = 0;

    return tiers.value.map((t, i) => {
        const range = t.up_to == null ? `above ${from}` : (from === 0 ? `first ${t.up_to}` : `${from + 1}–${t.up_to}`);
        const price = Number(t.unit_price) === 0 ? 'included' : `${money(t.unit_price)} each`;
        const capped = i === tiers.value.length - 1 && t.up_to != null ? ` · no more than ${t.up_to}` : '';
        from = t.up_to ?? from;

        return `${range} ${units.value}: ${price}${capped}`;
    });
});
</script>

<template>
    <fieldset class="ll-tiers" :aria-label="label">
        <legend class="ll-tiers__label">{{ label }}<span v-if="unit" class="ll-muted"> ({{ unit }})</span></legend>

        <p v-if="!tiers.length" class="ll-muted ll-small ll-tiers__none">Not offered on this plan.</p>

        <div v-for="(t, i) in tiers" :key="i" class="ll-tiers__row">
            <ApexNumber
                :model-value="t.up_to"
                :label="`${label}, tier ${i + 1}: up to`"
                label-placement="hidden"
                :placeholder="i === tiers.length - 1 ? '∞ unlimited' : 'up to'"
                :min="1"
                :readonly="readonly"
                :error="errors[`${i}.up_to`]"
                size="sm"
                @update:model-value="(v) => change(i, 'up_to', v)"
                @blur="emit('blur')"
            />
            <span class="ll-muted ll-small">{{ units }} at</span>
            <ApexNumber
                :model-value="t.unit_price"
                :label="`${label}, tier ${i + 1}: price each`"
                label-placement="hidden"
                :currency="currency"
                :min="0"
                :precision="2"
                :readonly="readonly"
                :error="errors[`${i}.unit_price`]"
                size="sm"
                @update:model-value="(v) => change(i, 'unit_price', v ?? 0)"
                @blur="emit('blur')"
            />
            <span class="ll-muted ll-small">each</span>
            <ApexButton v-if="!readonly" icon="close" icon-only :label="`Remove tier ${i + 1}`" variant="text" size="sm" rounded severity="secondary" @click="remove(i)" />
        </div>

        <ApexButton v-if="!readonly" :label="tiers.length ? 'Add tier' : 'Offer it'" icon="add" variant="text" size="sm" @click="add" />

        <ul v-if="tiers.length" class="ll-tiers__summary ll-muted ll-small">
            <li v-for="(line, i) in summary" :key="i">{{ line }}</li>
        </ul>
    </fieldset>
</template>

<style scoped>
.ll-tiers { border: 1px solid var(--border-subtle); border-radius: var(--r-md); padding: 0.75rem 1rem; margin: 0; display: grid; gap: 0.5rem; }
.ll-tiers__label { padding: 0 0.35rem; font-weight: 600; color: var(--fg-default); }
.ll-tiers__none { margin: 0; }
.ll-tiers__row { display: grid; grid-template-columns: 9rem auto 9rem auto 2rem; align-items: center; gap: 0.5rem; justify-content: start; }
.ll-tiers__summary { margin: 0.25rem 0 0; padding-inline-start: 1.1rem; }
</style>
