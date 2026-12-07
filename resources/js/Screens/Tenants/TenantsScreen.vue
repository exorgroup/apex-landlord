<script setup>
/**
 * Tenants — every workspace, with its plan and what it uses now (read live from each tenant's
 * database, so a usage column per catalogue resource). A row opens the tenant. From here an
 * operator provisions a tenant, suspends or reactivates one, or deletes one (typing its id).
 */
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useCan } from '@apex/autentica';
import { useServerTable } from '../../composables/useServerTable.js';
import { usePostAction } from '../../composables/usePostAction.js';
import ProvisionTenantDialog from './ProvisionTenantDialog.vue';
import SuspendTenantDialog from './SuspendTenantDialog.vue';
import DeleteTenantDialog from './DeleteTenantDialog.vue';

const props = defineProps({
    tenants: { type: Object, required: true },           // paginator of { id, company, domain, plan, cycle, usage, ok, suspended, licence }
    resourceColumns: { type: Array, default: () => [] }, // [{ key, label, unit }]
    filters: { type: Object, default: () => ({}) },
    plans: { type: Array, default: () => [] },
    rules: { type: Object, default: () => ({}) },        // { store, suspend }
    suspendCategories: { type: Array, default: undefined },
});

const RESOURCE = 'landlord_tenants';
const { can, canCustom } = useCan();
const canSuspend = computed(() => canCustom(RESOURCE, 'suspend'));   // a custom action (the gate checks the same)
const canDelete = computed(() => can(RESOURCE, 'delete'));
const post = usePostAction();

const columns = computed(() => [
    { field: 'id', header: 'Tenant', sortable: true, minWidth: '14rem' },
    { field: 'plan', header: 'Plan', minWidth: '9rem' },
    ...props.resourceColumns.map((c) => ({ field: `usage_${c.key}`, header: c.label, minWidth: '6rem', align: 'right' })),
    { field: 'status', header: 'Status', minWidth: '8rem' },
    { field: 'actions', header: '', minWidth: '7rem', frozen: true, alignFrozen: 'right', fixed: true },
]);

const { search, rows, first, sortField, sortOrder, onPage, onSort } = useServerTable('landlord.tenants.index', () => props.tenants, props.filters, 'created_at');

/* A data size keeps its unit ("25.06 MB"); a count stays bare. */
const DATA_UNITS = ['KB', 'MB', 'GB', 'TB'];
function usage(row, col) {
    const v = row.usage?.[col.key];
    if (!row.ok || v == null) return '—';

    return col.unit && DATA_UNITS.includes(String(col.unit).toUpperCase()) ? `${v} MB` : v;
}

/* One status, the most pressing first. */
function status(row) {
    if (row.suspended) return { label: 'Suspended', tone: 'danger' };
    if (!row.ok) return { label: 'Unreachable', tone: 'warn' };
    if (row.licence?.state === 'lapsed') return { label: 'Unpaid', tone: 'danger' };
    if (row.licence?.state === 'grace') return { label: 'Payment due', tone: 'warn' };

    return { label: 'Active', tone: 'success' };
}

const open = (row) => router.visit(route('landlord.tenants.show', row.id));

const provisioning = ref(false);
const suspending = ref(null);
const deleting = ref(null);

function reactivate(row) {
    post(route('landlord.tenants.unsuspend', row.id), {
        confirm: { tone: 'info', title: `Reactivate ${row.id}?`, message: 'Access is restored and the owner is emailed.', confirmText: 'Reactivate', cancelText: 'Cancel' },
        workingTitle: 'Reactivating…',
        doneTitle: 'Tenant reactivated',
        refusedTitle: 'Not reactivated',
    });
}

defineExpose({ openCreate: () => { provisioning.value = true; } });
</script>

<template>
    <div class="ll-card">
        <div class="ll-bar">
            <ApexInput v-model="search" class="ll-search" placeholder="Search tenant id" leading-icon="search" clearable aria-label="Search tenants" />
        </div>

        <ApexDataTable
            :value="tenants.data"
            :columns="columns"
            data-key="id"
            lazy
            paginator
            :rows="rows"
            :first="first"
            :total-records="tenants.total"
            :rows-per-page-options="[10, 25, 50]"
            :sort-field="sortField"
            :sort-order="sortOrder"
            grid-lines="horizontal"
            hoverable
            paginator-template="Showing {first} to {last} of {total} tenants"
            empty-message="No tenants yet."
            @page="onPage"
            @sort="onSort"
            @row-click="(e) => open(e.data)"
        >
            <template #cell:id="{ row }">
                <span class="ll-who">
                    <b>{{ row.company || row.id }}</b>
                    <code class="ll-key">{{ row.domain ?? row.id }}</code>
                </span>
            </template>

            <template #cell:plan="{ row }">
                {{ row.plan }}<span v-if="row.cycle" class="ll-muted ll-small"> · {{ row.cycle === 'annual' ? 'annual' : 'monthly' }}</span>
            </template>

            <template v-for="c in resourceColumns" :key="c.key" #[`cell:usage_${c.key}`]="{ row }">
                <span :class="{ 'll-muted': usage(row, c) === '—' }">{{ usage(row, c) }}</span>
            </template>

            <template #cell:status="{ row }">
                <span class="ll-chip" :data-tone="status(row).tone">{{ status(row).label }}</span>
            </template>

            <template #cell:actions="{ row }">
                <span class="ll-actions" @click.stop>
                    <ApexButton v-apex-tooltip.top="'Open'" icon="open_in_full" icon-only label="Open" variant="text" size="sm" rounded severity="secondary" @click="open(row)" />
                    <template v-if="canSuspend">
                        <ApexButton v-if="row.suspended" v-apex-tooltip.top="'Reactivate'" icon="check_circle" icon-only label="Reactivate" variant="text" size="sm" rounded severity="secondary" @click="reactivate(row)" />
                        <ApexButton v-else v-apex-tooltip.top="'Suspend'" icon="block" icon-only label="Suspend" variant="text" size="sm" rounded severity="secondary" @click="suspending = row" />
                    </template>
                    <ApexButton v-if="canDelete" v-apex-tooltip.top="'Delete'" icon="delete" icon-only label="Delete" variant="text" size="sm" rounded severity="danger" @click="deleting = row" />
                </span>
            </template>
        </ApexDataTable>
    </div>

    <ProvisionTenantDialog v-model:open="provisioning" :plans="plans" :rules="rules.store ?? {}" />
    <SuspendTenantDialog :open="!!suspending" :tenant="suspending" :categories="suspendCategories" :rules="rules.suspend ?? {}" @update:open="(v) => { if (!v) suspending = null; }" />
    <DeleteTenantDialog :open="!!deleting" :tenant="deleting" @update:open="(v) => { if (!v) deleting = null; }" />
</template>
