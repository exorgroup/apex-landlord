<script setup>
/**
 * Sales report — paid invoices and credit notes in a period, grouped by VAT treatment so the
 * operator can fill in the VAT return (each group names its return box) and the OSS return (EU
 * consumers, per country). The period is a query parameter; Export downloads the same rows as CSV.
 */
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useMoney } from '../../composables/useMoney.js';

const props = defineProps({
    report: { type: Object, required: true },    // { from, to, groups[], oss[], rows[], totals{ net, tax, count } }
    filters: { type: Object, default: () => ({}) },
});

const { money } = useMoney();
const from = ref(props.filters.from ?? props.report.from);
const to = ref(props.filters.to ?? props.report.to);

/* ApexDatePicker may hand back a Date; the server wants YYYY-MM-DD. */
const ymd = (d) => {
    if (!d) return null;
    if (typeof d === 'string') return d.slice(0, 10);
    const p = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
};

function run() {
    router.get(route('landlord.sales-report.index'), { from: ymd(from.value), to: ymd(to.value) }, { preserveState: true, preserveScroll: true });
}

const groupColumns = [
    { field: 'label', header: 'Treatment', minWidth: '18rem' },
    { field: 'box', header: 'Return box', minWidth: '7rem' },
    { field: 'count', header: 'Documents', minWidth: '6rem', align: 'right' },
    { field: 'net', header: 'Net', minWidth: '8rem', align: 'right' },
    { field: 'tax', header: 'VAT', minWidth: '7rem', align: 'right' },
];
const ossColumns = [
    { field: 'country', header: 'Country', minWidth: '8rem' },
    { field: 'count', header: 'Documents', minWidth: '6rem', align: 'right' },
    { field: 'net', header: 'Net', minWidth: '8rem', align: 'right' },
    { field: 'tax', header: 'VAT', minWidth: '7rem', align: 'right' },
];
const rowColumns = [
    { field: 'date', header: 'Date', sortable: true, minWidth: '7rem' },
    { field: 'type', header: 'Type', minWidth: '6rem' },
    { field: 'number', header: 'Number', sortable: true, minWidth: '9rem' },
    { field: 'tenant', header: 'Tenant', sortable: true, minWidth: '12rem' },
    { field: 'country', header: 'Country', sortable: true, minWidth: '5rem' },
    { field: 'vat_no', header: 'VAT no.', minWidth: '9rem' },
    { field: 'treatment', header: 'Treatment', minWidth: '14rem' },
    { field: 'net', header: 'Net', sortable: true, minWidth: '7rem', align: 'right' },
    { field: 'tax', header: 'VAT', sortable: true, minWidth: '6rem', align: 'right' },
];
</script>

<template>
    <div class="ll-card ll-period">
        <ApexDatePicker v-model="from" label="From" show-icon date-format="yy-mm-dd" />
        <ApexDatePicker v-model="to" label="To" show-icon date-format="yy-mm-dd" />
        <ApexButton label="Show" icon="refresh" @click="run" />
        <span class="ll-period__spacer" />
        <ApexButton
            label="Export CSV"
            icon="download"
            variant="outlined"
            :href="route('landlord.sales-report.export', { from: report.from, to: report.to })"
        />
    </div>

    <div class="ll-stats">
        <div class="ll-card ll-stat"><span class="ll-muted ll-small">Documents</span><b>{{ report.totals.count }}</b></div>
        <div class="ll-card ll-stat"><span class="ll-muted ll-small">Net sales</span><b>{{ money(report.totals.net) }}</b></div>
        <div class="ll-card ll-stat"><span class="ll-muted ll-small">VAT charged</span><b>{{ money(report.totals.tax) }}</b></div>
    </div>

    <section class="ll-card ll-block">
        <h2 class="ll-block__title">By VAT treatment</h2>
        <ApexDataTable :value="report.groups" :columns="groupColumns" data-key="key" grid-lines="horizontal" empty-message="No sales in this period.">
            <template #cell:box="{ row }"><code class="ll-code">{{ row.box }}</code></template>
            <template #cell:net="{ row }">{{ money(row.net) }}</template>
            <template #cell:tax="{ row }">{{ money(row.tax) }}</template>
        </ApexDataTable>
    </section>

    <section v-if="report.oss.length" class="ll-card ll-block">
        <h2 class="ll-block__title">EU consumers (OSS), by country</h2>
        <ApexDataTable :value="report.oss" :columns="ossColumns" data-key="country" grid-lines="horizontal">
            <template #cell:net="{ row }">{{ money(row.net) }}</template>
            <template #cell:tax="{ row }">{{ money(row.tax) }}</template>
        </ApexDataTable>
    </section>

    <section class="ll-card ll-block">
        <h2 class="ll-block__title">Documents</h2>
        <ApexDataTable
            :value="report.rows"
            :columns="rowColumns"
            data-key="number"
            paginator
            :rows="25"
            sort-field="date"
            :sort-order="1"
            grid-lines="horizontal"
            hoverable
            empty-message="No invoices or credit notes in this period."
        >
            <template #cell:number="{ row }"><code class="ll-code">{{ row.number }}</code></template>
            <template #cell:type="{ row }"><span class="ll-chip" :data-tone="row.type === 'invoice' ? 'info' : 'warn'">{{ row.type }}</span></template>
            <template #cell:vat_no="{ row }"><span :class="{ 'll-muted': !row.vat_no }">{{ row.vat_no || '—' }}</span></template>
            <template #cell:net="{ row }">{{ money(row.net) }}</template>
            <template #cell:tax="{ row }">{{ money(row.tax) }}</template>
        </ApexDataTable>
    </section>
</template>

<style scoped>
.ll-period { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 0.75rem; margin-block-end: 1rem; }
.ll-period__spacer { flex: 1; }
.ll-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: 1rem; margin-block-end: 1rem; }
.ll-stat { display: flex; flex-direction: column; gap: 0.25rem; }
.ll-stat b { font-size: var(--t-xl); color: var(--fg-default); }
.ll-block { margin-block-end: 1rem; }
.ll-block__title { margin: 0 0 0.75rem; font-size: var(--t-md); font-weight: 600; color: var(--fg-default); }
</style>
