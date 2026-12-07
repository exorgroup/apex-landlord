<script setup>
/**
 * Features — the catalogue's tier-set capabilities (on/off or a number). The REFERENCE screen for
 * the landlord (D21): every other screen follows this shape.
 *
 *   - Layout-free (D17, layer 4): no heading, no shell. A page wraps it and calls `openCreate()`
 *     from its own "Add" button.
 *   - Server-driven table: search / sort / page are query parameters, so the URL is shareable
 *     and the server paginates (ApexDataTable `lazy`).
 *   - One ApexForm modal for create, edit and view (read-only without update permission).
 *   - Validation (D19): field rules come from the Form Request (`rules` prop) and Precognition
 *     checks the server-only ones (a unique key) as the operator types.
 *   - Saves and deletes report through one apex-ui alert (useRecordActions, D20).
 *   - The kill switch asks first: it changes every tenant at once.
 */
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { useForm } from '@inertiajs/vue3';   // Precognition is built into Inertia's useForm (2.3+)
import { useApexAlert } from '@exorgroup/apex-ui';
import { useCan } from '@apex/autentica';
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';
import { useServerTable } from '../../composables/useServerTable.js';
import { useRecordDialog } from '../../composables/useRecordDialog.js';

const props = defineProps({
    features: { type: Object, required: true },        // Laravel paginator
    filters: { type: Object, default: () => ({}) },
    types: { type: Array, default: () => ['boolean', 'number'] },
    rules: { type: Object, default: () => ({}) },
});

const RESOURCE = 'landlord_catalog';
const { can } = useCan();
const canCreate = computed(() => can(RESOURCE, 'create'));
const canUpdate = computed(() => can(RESOURCE, 'update'));
const canDelete = computed(() => can(RESOURCE, 'delete'));

const { saveRecord, deleteRecord } = useRecordActions();
const { confirm } = useApexAlert();

const TYPE_LABELS = { boolean: 'On / off', number: 'Number' };

/* ── the table (server-driven) ── */
const columns = [
    { field: 'label', header: 'Feature', sortable: true, minWidth: '15rem' },
    { field: 'type', header: 'Type', sortable: true, minWidth: '7rem' },
    { field: 'unit', header: 'Unit', minWidth: '7rem' },
    { field: 'section', header: 'Section', minWidth: '9rem' },
    { field: 'globally_enabled', header: 'Status', minWidth: '9rem' },
    { field: 'sort_order', header: 'Order', sortable: true, minWidth: '5rem', align: 'right' },
    { field: 'actions', header: '', minWidth: '9rem', frozen: true, alignFrozen: 'right', fixed: true },
];

const { search, rows, first, sortField, sortOrder, onPage, onSort } = useServerTable('landlord.features.index', () => props.features, props.filters, 'sort_order');

/* ── the dialog ── */
const BLANK = { key: '', label: '', description: '', type: 'boolean', unit: '', section: '', sort_order: 0 };

const { editing, viewing, openCreate, openRow, requestClose, dialogOpen, field, close } = useRecordDialog({
    form: () => form, blank: BLANK, canUpdate, noun: 'feature',
});

/* ONE form, created once; method and url resolved per request (Precognition validates against them). */
const form = useForm(
    () => (editing.value ? 'put' : 'post'),
    () => (editing.value ? route('landlord.features.update', editing.value.id) : route('landlord.features.store')),
    { ...BLANK },
);

const schema = computed(() => ({
    eyebrow: 'Feature',
    icon: 'tune',
    title: viewing.value ? 'View Feature' : (editing.value ? 'Edit Feature' : 'New Feature'),
    subtitle: 'A capability that plans can switch on, with an optional measured unit.',
    layout: 'long',
    shell: 'modal',
    submitLabel: editing.value ? 'Save changes' : 'Create',
    sections: [{
        id: 'feature',
        columns: 2,
        fields: [
            { key: 'label', label: 'Label', type: 'text', rules: props.rules.label, help: 'What customers and operators see.' },
            { key: 'key', label: 'Key', type: 'text', rules: props.rules.key, help: 'lowercase_snake; used in code and plans.' },
            { key: 'type', label: 'Type', type: 'select', rules: props.rules.type, options: props.types.map((t) => ({ value: t, label: TYPE_LABELS[t] ?? t })) },
            { key: 'unit', label: 'Unit', type: 'text', rules: props.rules.unit, help: 'What is counted, e.g. "Display", "days", "GB".' },
            { key: 'section', label: 'Section', type: 'text', rules: props.rules.section, help: 'Groups features on the pricing page.' },
            { key: 'sort_order', label: 'Sort order', type: 'number', rules: props.rules.sort_order, min: 0 },
            { key: 'description', label: 'Description', type: 'textarea', rules: props.rules.description, span: 2, rows: 3 },
        ].map(field),
    }],
}));

function save() {
    const editingRow = editing.value;

    saveRecord(form, editingRow ? route('landlord.features.update', editingRow.id) : route('landlord.features.store'), {
        method: editingRow ? 'put' : 'post',
        savedTitle: editingRow ? 'Feature saved' : 'Feature created',
        onSuccess: close,
    });
}

function remove(row) {
    deleteRecord(route('landlord.features.destroy', row.id), {
        confirm: {
            tone: 'danger',
            title: `Archive “${row.label}”?`,
            message: 'Plans that include it lose it at their next snapshot. The key becomes free for a new feature.',
            confirmText: 'Archive',
            cancelText: 'Cancel',
        },
        deletingTitle: 'Archiving…',
        deletedTitle: 'Feature archived',
        refusedTitle: 'Not archived',
    });
}

async function toggle(row) {
    const enabling = !row.globally_enabled;
    const ok = await confirm({
        tone: enabling ? 'info' : 'warn',
        title: enabling ? `Enable “${row.label}” for every tenant?` : `Disable “${row.label}” for every tenant?`,
        message: enabling
            ? 'Tenants whose plan includes it get it back now.'
            : 'It disappears now for every tenant, whatever their plan includes (the global kill switch).',
        confirmText: enabling ? 'Enable' : 'Disable',
        cancelText: 'Cancel',
    });
    if (ok) router.post(route('landlord.features.toggle', row.id), {}, { preserveScroll: true });
}

defineExpose({ openCreate });
</script>

<template>
    <div class="ll-card">
        <div class="ll-bar">
            <ApexInput
                v-model="search"
                class="ll-search"
                placeholder="Search key or label"
                leading-icon="search"
                clearable
                aria-label="Search features"
            />
        </div>

        <ApexDataTable
            :value="features.data"
            :columns="columns"
            data-key="id"
            lazy
            paginator
            :rows="rows"
            :first="first"
            :total-records="features.total"
            :rows-per-page-options="[10, 25, 50]"
            :sort-field="sortField"
            :sort-order="sortOrder"
            grid-lines="horizontal"
            hoverable
            paginator-template="Showing {first} to {last} of {total} features"
            empty-message="No features yet."
            @page="onPage"
            @sort="onSort"
            @row-click="(e) => openRow(e.data)"
        >
            <template #cell:label="{ row }">
                <span class="ll-who">
                    <b>{{ row.label }}</b>
                    <code class="ll-key">{{ row.key }}</code>
                </span>
            </template>

            <template #cell:type="{ row }">
                {{ TYPE_LABELS[row.type] ?? row.type }}
            </template>

            <template #cell:unit="{ row }">
                <span :class="{ 'll-muted': !row.unit }">{{ row.unit || '—' }}</span>
            </template>

            <template #cell:section="{ row }">
                <span :class="{ 'll-muted': !row.section }">{{ row.section || '—' }}</span>
            </template>

            <template #cell:globally_enabled="{ row }">
                <span class="ll-chip" :data-tone="row.globally_enabled ? 'success' : 'warn'">
                    {{ row.globally_enabled ? 'Enabled' : 'Disabled for all' }}
                </span>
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
                        v-apex-tooltip.top="row.globally_enabled ? 'Disable for all tenants' : 'Enable for all tenants'"
                        :icon="row.globally_enabled ? 'toggle_on' : 'toggle_off'"
                        icon-only
                        :label="row.globally_enabled ? 'Disable for all tenants' : 'Enable for all tenants'"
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

