<script setup>
/**
 * Subscribe a tenant (or change its plan or quantities) from the console. Stripe invoices it
 * (no card needed, 14 days to pay). The country is what Stripe Tax computes VAT from; an EU
 * VAT number makes a business reverse-charged.
 *
 * Quantities are TOTALS, not extras: the plan's graduated price charges nothing for what is
 * included and each bracket above at its price, so the field starts at what is included.
 * Inertia's plain form: the subscribe route is not precognitive.
 */
import { computed, watch } from 'vue';
import { withRequired } from '../../composables/requiredMarks.js';
import { useForm } from '@inertiajs/vue3';
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';
import { useMoney } from '../../composables/useMoney.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    tenant: { type: Object, required: true },         // { id }
    plans: { type: Array, default: () => [] },         // [{ id, name, is_free, price_monthly, price_annual, resources: [{ key, label, unit, included, max, tiers, addonable }] }]
    coupons: { type: Array, default: () => [] },       // [{ id, name, code }]
    countries: { type: Array, default: () => [] },     // [{ value, label }]
    subscription: { type: Object, default: null },     // the current one, when changing
    rules: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:open']);
const { saveRecord } = useRecordActions();
const { money } = useMoney();

const changing = computed(() => !!props.subscription);
const form = useForm({ plan_id: null, cycle: 'monthly', country: null, vat_number: '', coupon_id: null, addons: {} });

const plan = computed(() => props.plans.find((p) => p.id === form.plan_id) ?? null);
const sellable = computed(() => (plan.value?.resources ?? []).filter((r) => r.addonable));

function resetQuantities() {
    form.addons = Object.fromEntries(sellable.value.map((r) => [r.key, r.included]));
}

watch(() => props.open, (open) => {
    if (!open) return;
    form.clearErrors();
    form.plan_id = props.plans.find((p) => p.name === props.subscription?.plan)?.id ?? props.plans[0]?.id ?? null;
    form.cycle = props.subscription?.cycle === 'annual' ? 'annual' : 'monthly';
    form.coupon_id = null;
    resetQuantities();
});
watch(() => form.plan_id, resetQuantities);

const shown = computed({ get: () => props.open, set: (v) => emit('update:open', v) });

const priceOf = (p, cycle) => (p.is_free ? 'Free' : `${money(cycle === 'annual' ? p.price_annual : p.price_monthly)} / ${cycle === 'annual' ? 'year' : 'month'}`);

const quantityHelp = (r) => {
    const parts = [`${r.included} included`];
    const paid = (r.tiers ?? []).filter((t) => Number(t.unit_price) > 0);
    if (paid.length) parts.push(`then ${money(paid[0].unit_price)} each`);
    if (r.max != null) parts.push(`at most ${r.max}`);

    return parts.join(', ');
};

const schema = computed(() => ({
    eyebrow: 'Subscription',
    icon: 'workspace_premium',
    title: changing.value ? `Change ${props.tenant.id}'s Subscription` : `Subscribe ${props.tenant.id}`,
    subtitle: 'Stripe invoices the tenant: no card needed, 14 days to pay.',
    layout: 'long',
    shell: 'modal',
    submitLabel: changing.value ? 'Update subscription' : 'Subscribe',
    sections: [
        {
            id: 'plan',
            title: 'Plan',
            icon: 'workspace_premium',
            columns: 2,
            fields: [
                { key: 'plan_id', label: 'Plan', type: 'select', rules: props.rules.plan_id, options: props.plans.map((p) => ({ value: p.id, label: `${p.name} · ${priceOf(p, form.cycle)}` })) },
                { key: 'cycle', label: 'Billed', type: 'segmented', rules: props.rules.cycle, options: [{ value: 'monthly', label: 'Monthly' }, { value: 'annual', label: 'Annually' }] },
                ...(!changing.value && props.coupons.length
                    ? [{ key: 'coupon_id', label: 'Coupon', type: 'select', options: props.coupons.map((c) => ({ value: c.id, label: `${c.code} · ${c.name}` })), placeholder: 'None', clearable: true, span: 2 }]
                    : []),
            ],
        },
        ...(sellable.value.length ? [{
            id: 'quantities',
            title: 'Quantities',
            icon: 'database',
            subtitle: 'Totals: what is included costs nothing; each unit above is charged at the plan\'s price.',
            columns: 2,
            fields: sellable.value.map((r) => ({
                key: `addons.${r.key}`,
                label: r.unit ? `${r.label} (${r.unit})` : r.label,
                type: 'number',
                min: 0,
                ...(r.max != null ? { max: r.max } : {}),
                help: quantityHelp(r),
            })),
        }] : []),
        {
            id: 'tax',
            title: 'Tax',
            icon: 'receipt_long',
            columns: 2,
            fields: [
                { key: 'country', label: 'Billing country', type: 'select', rules: props.rules.country, options: props.countries, filter: true, placeholder: 'Choose a country', help: 'Stripe Tax works out the VAT from it.' },
                { key: 'vat_number', label: 'VAT number', type: 'text', rules: props.rules.vat_number, placeholder: 'e.g. MT12345678', help: 'An EU business with a valid number is reverse-charged.' },
            ],
        },
    ],
}));

function save() {
    saveRecord(form, route('landlord.tenants.subscribe', props.tenant.id), {
        method: 'post',
        savingTitle: changing.value ? 'Updating the subscription…' : 'Subscribing…',
        savedTitle: changing.value ? 'Subscription updated' : 'Subscribed',
        onSuccess: () => emit('update:open', false),
    });
}
/* The required marks from each field's rules. */
const markedSchema = computed(() => withRequired(schema.value));
</script>

<template>
    <ApexForm v-model:open="shown" :schema="markedSchema" :form="form" shell="modal" @submit="save" @cancel="shown = false" />
</template>
