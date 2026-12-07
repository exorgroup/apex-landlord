<script setup>
/**
 * Resources — the catalogue's countable, purchasable capacities (users, storage…), priced per
 * plan in graduated tiers on the Plans screen. Built to the Features reference (D21).
 * A resource's `key` is how the application counts its usage (`landlord.resources`).
 */
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';   // Precognition is built into Inertia's useForm (2.3+)
import { useCan } from '@apex/autentica';
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';
import { useServerTable } from '../../composables/useServerTable.js';
import { useRecordDialog } from '../../composables/useRecordDialog.js';

const props = defineProps({
    resources: { type: Object, required: true },       // Laravel paginator
    filters: { type: Object, default: () => ({}) },
    rules: { type: Object, default: () => ({}) },
});

const RESOURCE = 'landlord_catalog';
const { can } = useCan();
const canUpdate = computed(() => can(RESOURCE, 'update'));
const canDelete = computed(() => can(RESOURCE, 'delete'));
const { saveRecord, deleteRecord } = useRecordActions();

const columns = [
    { field: 'label', header: 'Resource', sortable: true, minWidth: '15rem' },
    { field: 'unit', header: 'Unit', minWidth: '7rem' },
    { field: 'section', header: 'Section', minWidth: '9rem' },
    { field: 'sort_order', header: 'Order', sortable: true, minWidth: '5rem', align: 'right' },
    { field: 'actions', header: '', minWidth: '7rem', frozen: true, alignFrozen: 'right', fixed: true },
];

const { search, rows, first, sortField, sortOrder, onPage, onSort } = useServerTable('landlord.resources.index', () => props.resources, props.filters, 'sort_order');

const BLANK = { key: '', label: '', description: '', unit: '', section: '', sort_order: 0 };

const { editing, viewing, openCreate, openRow, requestClose, dialogOpen, field, close } = useRecordDialog({
    form: () => form, blank: BLANK, canUpdate, noun: 'resource',
});

const form = useForm(
    () => (editing.value ? 'put' : 'post'),
    () => (editing.value ? route('landlord.resources.update', editing.value.id) : route('landlord.resources.store')),
    { ...BLANK },
);

const schema = computed(() => ({
    eyebrow: 'Resource',
    icon: 'database',
    title: viewing.value ? 'Resource' : (editing.value ? 'Edit Resource' : 'New Resource'),
    subtitle: 'A capacity plans include and customers can buy more of.',
    submitLabel: editing.value ? 'Save changes' : 'Create',
    layout: 'long',
    shell: 'modal',
    sections: [{
        id: 'resource',
        title: 'Resource',
        icon: 'database',
        columns: 2,
        fields: [
            { key: 'label', label: 'Label', type: 'text', rules: props.rules.label, span: 2, help: 'What customers and operators see.' },
            { key: 'key', label: 'Key', type: 'text', rules: props.rules.key, help: 'How the application counts usage: lowercase letters, digits and underscores.' },
            { key: 'unit', label: 'Unit', type: 'text', rules: props.rules.unit, help: 'E.g. "users", "GB".' },
            { key: 'section', label: 'Section', type: 'text', rules: props.rules.section },
            { key: 'sort_order', label: 'Order', type: 'number', rules: props.rules.sort_order, min: 0 },
            { key: 'description', label: 'Description', type: 'textarea', rules: props.rules.description, span: 2, rows: 3 },
        ].map(field),
    }],
}));

function save() {
    const editingRow = editing.value;

    saveRecord(form, editingRow ? route('landlord.resources.update', editingRow.id) : route('landlord.resources.store'), {
        method: editingRow ? 'put' : 'post',
        savedTitle: editingRow ? 'Resource saved' : 'Resource created',
        onSuccess: close,
    });
}

function remove(row) {
    deleteRecord(route('landlord.resources.destroy', row.id), {
        confirm: {
            tone: 'danger',
            title: `Archive “${row.label}”?`,
            message: 'Plans stop offering it at their next snapshot; tenants then cannot add more. The key becomes free.',
            confirmText: 'Archive',
            cancelText: 'Cancel',
        },
        deletingTitle: 'Archiving…',
        deletedTitle: 'Resource archived',
        refusedTitle: 'Not archived',
    });
}

defineExpose({ openCreate });
</script>

<template>
    <div class="ll-card">
        <div class="ll-bar">
            <ApexInput v-model="search" class="ll-search" placeholder="Search key or label" leading-icon="search" clearable aria-label="Search resources" />
        </div>

        <ApexDataTable
            :value="resources.data"
            :columns="columns"
            data-key="id"
            lazy
            paginator
            :rows="rows"
            :first="first"
            :total-records="resources.total"
            :rows-per-page-options="[10, 25, 50]"
            :sort-field="sortField"
            :sort-order="sortOrder"
            grid-lines="horizontal"
            hoverable
            paginator-template="Showing {first} to {last} of {total} resources"
            empty-message="No resources yet."
            @page="onPage"
            @sort="onSort"
            @row-click="(e) => openRow(e.data)"
        >
            <template #cell:label="{ row }">
                <span class="ll-who"><b>{{ row.label }}</b><code class="ll-key">{{ row.key }}</code></span>
            </template>
            <template #cell:unit="{ row }"><span :class="{ 'll-muted': !row.unit }">{{ row.unit || '—' }}</span></template>
            <template #cell:section="{ row }"><span :class="{ 'll-muted': !row.section }">{{ row.section || '—' }}</span></template>
            <template #cell:actions="{ row }">
                <span class="ll-actions" @click.stop>
                    <ApexButton v-apex-tooltip.top="canUpdate ? 'Edit' : 'View'" :icon="canUpdate ? 'edit' : 'visibility'" icon-only :label="canUpdate ? 'Edit' : 'View'" variant="text" size="sm" rounded severity="secondary" @click="openRow(row)" />
                    <ApexButton v-if="canDelete" v-apex-tooltip.top="'Archive'" icon="delete" icon-only label="Archive" variant="text" size="sm" rounded severity="danger" @click="remove(row)" />
                </span>
            </template>
        </ApexDataTable>
    </div>

    <ApexForm v-model:open="dialogOpen" :schema="schema" :form="form" shell="modal" :actions="!viewing" @submit="save" @cancel="requestClose" />
</template>
