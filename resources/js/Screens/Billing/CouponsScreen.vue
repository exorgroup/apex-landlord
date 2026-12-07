<script setup>
/**
 * Coupons — discounts synced to Stripe (a Coupon + a Promotion Code). Built to the Features
 * reference (D21); what is particular to coupons:
 *
 *   - The discount is a percentage OR a fixed amount, and repeating coupons need a number of
 *     months: the form shows only the field that applies.
 *   - A fixed amount is typed in the currency (e.g. 10.00) and stored in cents by the server.
 *   - "Used" is Stripe's live redemption count.
 *   - Changing the terms creates a NEW Stripe coupon (Stripe coupons are immutable); customers
 *     already using it keep the old terms. The dialog says so.
 *   - Active/inactive switches the promotion code; archive also deactivates it.
 */
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { useForm } from '@inertiajs/vue3';   // Precognition is built into Inertia's useForm (2.3+)
import { useCan } from '@apex/autentica';
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';
import { useServerTable } from '../../composables/useServerTable.js';
import { useRecordDialog } from '../../composables/useRecordDialog.js';

const props = defineProps({
    coupons: { type: Object, required: true },        // Laravel paginator
    filters: { type: Object, default: () => ({}) },
    plans: { type: Array, default: () => [] },         // [{ id, name }]
    rules: { type: Object, default: () => ({}) },
    currency: { type: Object, default: () => ({ code: 'eur', symbol: '€' }) },
});

const RESOURCE = 'landlord_coupons';
const { can } = useCan();
const canCreate = computed(() => can(RESOURCE, 'create'));
const canUpdate = computed(() => can(RESOURCE, 'update'));
const canDelete = computed(() => can(RESOURCE, 'delete'));

const { saveRecord, deleteRecord } = useRecordActions();

const DURATIONS = [
    { value: 'once', label: 'Once' },
    { value: 'repeating', label: 'Repeating' },
    { value: 'forever', label: 'Forever' },
];
const TYPES = [
    { value: 'percent', label: 'Percent off' },
    { value: 'amount', label: 'Amount off' },
];

const tomorrow = () => { const d = new Date(); d.setDate(d.getDate() + 1); d.setHours(0, 0, 0, 0); return d; };
const money = (cents) => `${props.currency.symbol}${(Number(cents ?? 0) / 100).toFixed(2)}`;
const discountText = (c) => (c.discount_type === 'percent' ? `${Number(c.percent_off)}%` : money(c.amount_off));
const durationText = (c) => (c.duration === 'repeating'
    ? `${c.duration_in_months} month${c.duration_in_months === 1 ? '' : 's'}`
    : DURATIONS.find((d) => d.value === c.duration)?.label ?? c.duration);
const plansText = (ids) => (ids?.length
    ? ids.map((id) => props.plans.find((p) => p.id === id)?.name ?? `#${id}`).join(', ')
    : 'All plans');

/* ── the table (server-driven) ── */
const columns = [
    { field: 'code', header: 'Coupon', sortable: true, minWidth: '14rem' },
    { field: 'discount', header: 'Discount', minWidth: '7rem' },
    { field: 'duration', header: 'Duration', minWidth: '8rem' },
    { field: 'plans', header: 'Plans', minWidth: '10rem' },
    { field: 'used', header: 'Used', minWidth: '6rem', align: 'right' },
    { field: 'is_active', header: 'Status', minWidth: '8rem' },
    { field: 'actions', header: '', minWidth: '9rem', frozen: true, alignFrozen: 'right', fixed: true },
];

const { search, rows, first, sortField, sortOrder, onPage, onSort } = useServerTable('landlord.coupons.index', () => props.coupons, props.filters, 'created_at');

/* ── the dialog ── */
const BLANK = {
    name: '', code: '', discount_type: 'percent', percent_off: null, amount_off: null,
    duration: 'once', duration_in_months: null, max_redemptions: null, expires_at: null,
    plan_ids: [], is_active: true,
};
const { editing, viewing, openCreate, openRow, requestClose, dialogOpen, field, close } = useRecordDialog({
    form: () => form,
    blank: BLANK,
    canUpdate,
    noun: 'coupon',
    toForm: (row) => ({
        ...row,
        percent_off: row.percent_off != null ? Number(row.percent_off) : null,
        amount_off: row.amount_off != null ? row.amount_off / 100 : null,   // cents → the currency
        plan_ids: row.plan_ids ?? [],
    }),
});

const form = useForm(
    () => (editing.value ? 'put' : 'post'),
    () => (editing.value ? route('landlord.coupons.update', editing.value.id) : route('landlord.coupons.store')),
    { ...BLANK },
);

/* The record dialog as the console's others (APEX Pando): an eyebrow + icon header, a sidebar of
   two sections, labels above the fields. Active / inactive is the list's toggle, not a field. */
const schema = computed(() => ({
    eyebrow: 'Coupon',
    icon: 'local_offer',
    title: viewing.value ? 'Coupon' : (editing.value ? 'Edit Coupon' : 'New Coupon'),
    subtitle: editing.value
        ? (form.code ? form.code.toUpperCase() : 'A discount code customers redeem at checkout.')
        : 'Create a discount code customers can redeem at checkout.',
    layout: 'sidebar',
    shell: 'modal',
    submitLabel: editing.value ? 'Save changes' : 'Create',
    sections: [
        {
            id: 'discount',
            title: 'Discount',
            icon: 'local_offer',
            columns: 2,
            subtitle: editing.value ? 'Changing the discount creates a new Stripe coupon; customers already using it keep their terms.' : undefined,
            fields: [
                { key: 'name', label: 'Name', type: 'text', rules: props.rules.name, help: 'For operators; Stripe shows it on invoices.' },
                { key: 'code', label: 'Code', type: 'text', rules: props.rules.code, help: 'UPPERCASE, e.g. CHARITY100.' },
                { key: 'discount_type', label: 'Discount', type: 'select', rules: props.rules.discount_type, options: TYPES },
                form.discount_type === 'percent'
                    ? { key: 'percent_off', label: 'Percent off', type: 'number', rules: props.rules.percent_off, unit: '%', min: 1, max: 100, precision: 2 }
                    : { key: 'amount_off', label: `Amount off (${props.currency.symbol})`, type: 'number', rules: props.rules.amount_off, min: 0.01, precision: 2 },
                { key: 'duration', label: 'Duration', type: 'select', rules: props.rules.duration, options: DURATIONS, help: 'How many invoices it applies to.' },
                ...(form.duration === 'repeating'
                    ? [{ key: 'duration_in_months', label: 'Months', type: 'number', rules: props.rules.duration_in_months, min: 1 }]
                    : []),
            ].map(field),
        },
        {
            id: 'restrictions',
            title: 'Restrictions',
            icon: 'lock',
            columns: 2,
            fields: [
                { key: 'max_redemptions', label: 'Max redemptions', type: 'number', rules: props.rules.max_redemptions, min: 1, help: 'Blank = unlimited.' },
                /* The server wants a date after today: the picker offers no earlier one. */
                { key: 'expires_at', label: 'Expires', type: 'date', help: 'Blank = never.', props: { minDate: tomorrow() } },
                {
                    key: 'plan_ids',
                    label: 'Restrict to plans',
                    type: 'multiselect',
                    options: props.plans.map((p) => ({ value: p.id, label: p.name })),
                    placeholder: 'All plans',
                    span: 2,
                    help: 'None selected = applies to all plans.',
                },
            ].map(field),
        },
    ],
}));

function save() {
    const editingRow = editing.value;

    saveRecord(form, editingRow ? route('landlord.coupons.update', editingRow.id) : route('landlord.coupons.store'), {
        method: editingRow ? 'put' : 'post',
        savingTitle: 'Saving and syncing to Stripe…',
        savedTitle: editingRow ? 'Coupon saved' : 'Coupon created',
        onSuccess: close,
    });
}

function remove(row) {
    deleteRecord(route('landlord.coupons.destroy', row.id), {
        confirm: {
            tone: 'danger',
            title: `Archive ${row.code}?`,
            message: 'The code stops working at checkout now. Customers already using it keep their discount.',
            confirmText: 'Archive',
            cancelText: 'Cancel',
        },
        deletingTitle: 'Archiving…',
        deletedTitle: 'Coupon archived',
        refusedTitle: 'Not archived',
    });
}

function toggle(row) {
    router.post(route('landlord.coupons.toggle', row.id), {}, { preserveScroll: true });
}

defineExpose({ openCreate });
</script>

<template>
    <div class="ll-card">
        <div class="ll-bar">
            <ApexInput
                v-model="search"
                class="ll-search"
                placeholder="Search code or name"
                leading-icon="search"
                clearable
                aria-label="Search coupons"
            />
        </div>

        <ApexDataTable
            :value="coupons.data"
            :columns="columns"
            data-key="id"
            lazy
            paginator
            :rows="rows"
            :first="first"
            :total-records="coupons.total"
            :rows-per-page-options="[10, 25, 50]"
            :sort-field="sortField"
            :sort-order="sortOrder"
            grid-lines="horizontal"
            hoverable
            paginator-template="Showing {first} to {last} of {total} coupons"
            empty-message="No coupons yet."
            @page="onPage"
            @sort="onSort"
            @row-click="(e) => openRow(e.data)"
        >
            <template #cell:code="{ row }">
                <span class="ll-who">
                    <code class="ll-code">{{ row.code }}</code>
                    <span class="ll-muted ll-small">{{ row.name }}</span>
                </span>
            </template>

            <template #cell:discount="{ row }"><b>{{ discountText(row) }}</b></template>

            <template #cell:duration="{ row }">{{ durationText(row) }}</template>

            <template #cell:plans="{ row }">
                <span :class="{ 'll-muted': !row.plan_ids?.length }">{{ plansText(row.plan_ids) }}</span>
            </template>

            <template #cell:used="{ row }">
                <span v-if="row.used === null" v-apex-tooltip.top="'Stripe could not be reached'" class="ll-muted">—</span>
                <span v-else>{{ row.used }}<span v-if="row.max_redemptions" class="ll-muted"> / {{ row.max_redemptions }}</span></span>
            </template>

            <template #cell:is_active="{ row }">
                <span class="ll-chip" :data-tone="row.is_active ? 'success' : 'muted'">{{ row.is_active ? 'Active' : 'Inactive' }}</span>
                <span v-if="row.expires_at" class="ll-muted ll-small ll-expiry">until {{ row.expires_at }}</span>
            </template>

            <template #cell:actions="{ row }">
                <span class="ll-actions" @click.stop>
                    <ApexButton
                        v-apex-tooltip.top="canUpdate ? 'Edit' : 'View'"
                        :icon="canUpdate ? 'edit' : 'visibility'"
                        icon-only
                        :label="canUpdate ? 'Edit' : 'View'"
                        variant="text"
                        size="sm"
                        rounded
                        severity="secondary"
                        @click="openRow(row)"
                    />
                    <ApexButton
                        v-if="canUpdate"
                        v-apex-tooltip.top="row.is_active ? 'Deactivate' : 'Activate'"
                        :icon="row.is_active ? 'toggle_on' : 'toggle_off'"
                        icon-only
                        :label="row.is_active ? 'Deactivate' : 'Activate'"
                        variant="text"
                        size="sm"
                        rounded
                        severity="secondary"
                        @click="toggle(row)"
                    />
                    <ApexButton
                        v-if="canDelete"
                        v-apex-tooltip.top="'Archive'"
                        icon="delete"
                        icon-only
                        label="Archive"
                        variant="text"
                        size="sm"
                        rounded
                        severity="danger"
                        @click="remove(row)"
                    />
                </span>
            </template>
        </ApexDataTable>
    </div>

    <ApexForm
        v-model:open="dialogOpen"
        :schema="schema"
        :form="form"
        shell="modal"
        :actions="!viewing"
        @submit="save"
        @cancel="requestClose"
    />
</template>

<style scoped>
.ll-expiry { display: block; margin-block-start: 0.2rem; }
</style>
