<script setup>
/**
 * Invoices — the finalised Stripe invoices of every tenant, read from Stripe on each visit (no
 * local copy), so the table sorts and searches in the browser. The PDF and Stripe's hosted page
 * open in a new tab.
 */
import { useMoney } from '../../composables/useMoney.js';

defineProps({
    invoices: { type: Array, required: true },   // [{ id, number, tenant, tenant_id, subtotal, tax, total, status, date, pdf, url }]
});

const { money } = useMoney();
const TONES = { paid: 'success', open: 'info', uncollectible: 'danger', void: 'muted', draft: 'muted' };

const columns = [
    { field: 'date', header: 'Date', sortable: true, minWidth: '7rem' },
    { field: 'number', header: 'Number', sortable: true, minWidth: '9rem' },
    { field: 'tenant', header: 'Tenant', sortable: true, minWidth: '14rem' },
    { field: 'subtotal', header: 'Net', sortable: true, minWidth: '7rem', align: 'right' },
    { field: 'tax', header: 'VAT', sortable: true, minWidth: '6rem', align: 'right' },
    { field: 'total', header: 'Total', sortable: true, minWidth: '7rem', align: 'right' },
    { field: 'status', header: 'Status', sortable: true, minWidth: '7rem' },
    { field: 'actions', header: '', minWidth: '6rem', frozen: true, alignFrozen: 'right', fixed: true },
];
</script>

<template>
    <div class="ll-card">
        <ApexDataTable
            :value="invoices"
            :columns="columns"
            data-key="id"
            paginator
            :rows="25"
            :rows-per-page-options="[25, 50, 100]"
            sort-field="date"
            :sort-order="-1"
            show-global-filter
            :global-filter-fields="['number', 'tenant', 'tenant_id', 'status']"
            global-filter-placeholder="Search number, tenant or status"
            grid-lines="horizontal"
            hoverable
            paginator-template="Showing {first} to {last} of {total} invoices"
            empty-message="No invoices yet (or Stripe could not be reached)."
        >
            <template #cell:number="{ row }"><code class="ll-code">{{ row.number || '—' }}</code></template>
            <template #cell:tenant="{ row }">
                <span class="ll-who"><b>{{ row.tenant }}</b><code class="ll-key">{{ row.tenant_id }}</code></span>
            </template>
            <template #cell:subtotal="{ row }">{{ money(row.subtotal) }}</template>
            <template #cell:tax="{ row }">{{ money(row.tax) }}</template>
            <template #cell:total="{ row }"><b>{{ money(row.total) }}</b></template>
            <template #cell:status="{ row }">
                <span class="ll-chip ll-cap" :data-tone="TONES[row.status] ?? 'muted'">{{ row.status }}</span>
            </template>
            <template #cell:actions="{ row }">
                <span class="ll-actions">
                    <ApexButton v-if="row.pdf" v-apex-tooltip.top="'Download PDF'" icon="picture_as_pdf" icon-only label="Download PDF" variant="text" size="sm" rounded severity="secondary" :href="row.pdf" target="_blank" />
                    <ApexButton v-if="row.url" v-apex-tooltip.top="'Open in Stripe'" icon="open_in_new" icon-only label="Open in Stripe" variant="text" size="sm" rounded severity="secondary" :href="row.url" target="_blank" />
                </span>
            </template>
        </ApexDataTable>
    </div>
</template>

<style scoped>
.ll-cap { text-transform: capitalize; }
</style>
