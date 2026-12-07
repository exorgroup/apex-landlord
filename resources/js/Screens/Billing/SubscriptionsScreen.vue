<script setup>
/**
 * Subscriptions — every tenant's Stripe subscription (Cashier's local copy). Read-only: a row
 * opens the tenant, where the subscription is managed.
 */
import { router } from '@inertiajs/vue3';
import { useServerTable } from '../../composables/useServerTable.js';

const props = defineProps({
    subscriptions: { type: Object, required: true },   // Laravel paginator of { id, tenant_id, tenant, plan, cycle, status, items }
    filters: { type: Object, default: () => ({}) },
});

/* Stripe's statuses → a chip tone. */
const TONES = { active: 'success', trialing: 'info', past_due: 'warn', unpaid: 'danger', incomplete: 'warn', incomplete_expired: 'muted', canceled: 'muted', paused: 'muted' };
const statusText = (s) => (s ? s.charAt(0).toUpperCase() + s.slice(1).replaceAll('_', ' ') : '—');

const columns = [
    { field: 'tenant_id', header: 'Tenant', sortable: true, minWidth: '16rem' },
    { field: 'plan', header: 'Plan', minWidth: '10rem' },
    { field: 'cycle', header: 'Billed', minWidth: '7rem' },
    { field: 'items', header: 'Items', minWidth: '5rem', align: 'right' },
    { field: 'stripe_status', header: 'Status', sortable: true, minWidth: '8rem' },
];

const { search, rows, first, sortField, sortOrder, onPage, onSort } = useServerTable('landlord.subscriptions.index', () => props.subscriptions, props.filters, 'created_at');

const open = (row) => router.visit(route('landlord.tenants.show', row.tenant_id));
</script>

<template>
    <div class="ll-card">
        <div class="ll-bar">
            <ApexInput v-model="search" class="ll-search" placeholder="Search tenant" leading-icon="search" clearable aria-label="Search subscriptions" />
        </div>

        <ApexDataTable
            :value="subscriptions.data"
            :columns="columns"
            data-key="id"
            lazy
            paginator
            :rows="rows"
            :first="first"
            :total-records="subscriptions.total"
            :rows-per-page-options="[10, 25, 50]"
            :sort-field="sortField"
            :sort-order="sortOrder"
            grid-lines="horizontal"
            hoverable
            paginator-template="Showing {first} to {last} of {total} subscriptions"
            empty-message="No subscriptions yet."
            @page="onPage"
            @sort="onSort"
            @row-click="(e) => open(e.data)"
        >
            <template #cell:tenant_id="{ row }">
                <span class="ll-who"><b>{{ row.tenant }}</b><code class="ll-key">{{ row.tenant_id }}</code></span>
            </template>
            <template #cell:cycle="{ row }"><span class="ll-cap">{{ row.cycle }}</span></template>
            <template #cell:stripe_status="{ row }">
                <span class="ll-chip" :data-tone="TONES[row.status] ?? 'muted'">{{ statusText(row.status) }}</span>
            </template>
        </ApexDataTable>
    </div>
</template>

<style scoped>
.ll-cap { text-transform: capitalize; }
</style>
