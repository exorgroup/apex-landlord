<script setup>
/**
 * Operators — the people who run this console (central accounts on apex-autentica). Built to the
 * Features reference (D21); what is particular to operators:
 *
 *   - Access is group membership; what a group may do is edited on Groups & permissions.
 *   - No password field: a new operator gets a set-password email, and one can be re-sent.
 *   - Block suspends the account (apex-autentica) and ends their sessions; it is reversible.
 *   - Only a Landlord Administrator may grant that group or act on an administrator; nobody
 *     may block or delete themselves. The server enforces all of it; the screen just does
 *     not offer what would be refused.
 */
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useForm } from '@inertiajs/vue3';   // Precognition is built into Inertia's useForm (2.3+)
import { useCan } from '@apex/autentica';
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';
import { useServerTable } from '../../composables/useServerTable.js';
import { useRecordDialog } from '../../composables/useRecordDialog.js';
import { usePostAction } from '../../composables/usePostAction.js';

const props = defineProps({
    users: { type: Object, required: true },             // Laravel paginator of { id, name, email, groups[], blocked, is_admin }
    filters: { type: Object, default: () => ({}) },
    assignableGroups: { type: Array, default: () => [] }, // group names this operator may hand out
    canAssignAdmin: { type: Boolean, default: false },
    adminGroup: { type: String, default: 'Landlord Administrators' },
    rules: { type: Object, default: () => ({}) },
});

const RESOURCE = 'landlord_operators';
const { can } = useCan();
const canUpdate = computed(() => can(RESOURCE, 'update'));
const canDelete = computed(() => can(RESOURCE, 'delete'));
const me = computed(() => usePage().props.auth?.user?.id);

const { saveRecord, deleteRecord } = useRecordActions();
const post = usePostAction();

/* What this operator may do to a row (the server refuses the rest). */
const mayTouch = (row) => !row.is_admin || props.canAssignAdmin;
const isMe = (row) => row.id === me.value;

const columns = [
    { field: 'name', header: 'Operator', sortable: true, minWidth: '16rem' },
    { field: 'groups', header: 'Groups', minWidth: '14rem' },
    { field: 'blocked', header: 'Status', minWidth: '7rem' },
    { field: 'actions', header: '', minWidth: '11rem', frozen: true, alignFrozen: 'right', fixed: true },
];

const { search, rows, first, sortField, sortOrder, onPage, onSort } = useServerTable('landlord.users.index', () => props.users, props.filters, 'name');

/* ── the dialog ── */
const BLANK = { name: '', email: '', groups: [] };
const rowCanUpdate = computed(() => canUpdate.value && (!editing.value || mayTouch(editing.value)));
const { editing, viewing, openCreate, openRow, requestClose, dialogOpen, field, close } = useRecordDialog({
    form: () => form, blank: BLANK, canUpdate: rowCanUpdate, noun: 'operator',
    toForm: (row) => ({ ...row, groups: [...(row.groups ?? [])] }),
});

const form = useForm(
    () => (editing.value ? 'put' : 'post'),
    () => (editing.value ? route('landlord.users.update', editing.value.id) : route('landlord.users.store')),
    { ...BLANK },
);

/* An administrator's own groups stay listed for a viewer who may not grant them. */
const groupOptions = computed(() => [...new Set([...props.assignableGroups, ...(editing.value?.groups ?? [])])]
    .map((g) => ({ value: g, label: g, disabled: g === props.adminGroup && !props.canAssignAdmin })));

const schema = computed(() => ({
    title: viewing.value ? 'View operator' : (editing.value ? 'Edit operator' : 'New operator'),
    subtitle: editing.value ? editing.value.email : 'They get an email to set their own password.',
    layout: 'long',
    shell: 'modal',
    sections: [{
        id: 'operator',
        title: 'Operator',
        icon: 'badge',
        columns: 2,
        fields: [
            { key: 'name', label: 'Name', type: 'text', rules: props.rules.name },
            { key: 'email', label: 'Email', type: 'email', rules: props.rules.email },
            {
                key: 'groups',
                label: 'Groups',
                type: 'multiselect',
                rules: props.rules.groups,
                options: groupOptions.value,
                span: 2,
                help: 'What each group may do is set on Groups & permissions.',
            },
        ].map(field),
    }],
}));

function save() {
    const editingRow = editing.value;
    saveRecord(form, editingRow ? route('landlord.users.update', editingRow.id) : route('landlord.users.store'), {
        method: editingRow ? 'put' : 'post',
        savingTitle: editingRow ? 'Saving…' : 'Creating and sending the set-password email…',
        savedTitle: editingRow ? 'Operator saved' : 'Operator created',
        onSuccess: close,
    });
}

function sendReset(row) {
    post(route('landlord.users.send-reset', row.id), {
        confirm: { tone: 'info', title: `Email ${row.name} a set-password link?`, message: `It goes to ${row.email}. Their current password keeps working until they use it.`, confirmText: 'Send', cancelText: 'Cancel' },
        workingTitle: 'Sending…',
        doneTitle: 'Email sent',
        refusedTitle: 'Not sent',
    });
}

function toggleBlock(row) {
    post(route('landlord.users.block', row.id), {
        confirm: row.blocked
            ? { tone: 'info', title: `Unblock ${row.name}?`, message: 'They can sign in again.', confirmText: 'Unblock', cancelText: 'Cancel' }
            : { tone: 'warn', title: `Block ${row.name}?`, message: 'They are signed out everywhere now and cannot sign in until unblocked.', confirmText: 'Block', cancelText: 'Cancel' },
        workingTitle: row.blocked ? 'Unblocking…' : 'Blocking…',
        doneTitle: row.blocked ? 'Operator unblocked' : 'Operator blocked',
        refusedTitle: row.blocked ? 'Not unblocked' : 'Not blocked',
    });
}

function remove(row) {
    deleteRecord(route('landlord.users.destroy', row.id), {
        confirm: { tone: 'danger', title: `Delete ${row.name}?`, message: 'They lose access to the console. Blocking is the reversible option.', confirmText: 'Delete', cancelText: 'Cancel' },
        deletedTitle: 'Operator deleted',
    });
}

defineExpose({ openCreate });
</script>

<template>
    <div class="ll-card">
        <div class="ll-bar">
            <ApexInput v-model="search" class="ll-search" placeholder="Search name or email" leading-icon="search" clearable aria-label="Search operators" />
        </div>

        <ApexDataTable
            :value="users.data"
            :columns="columns"
            data-key="id"
            lazy
            paginator
            :rows="rows"
            :first="first"
            :total-records="users.total"
            :rows-per-page-options="[10, 25, 50]"
            :sort-field="sortField"
            :sort-order="sortOrder"
            grid-lines="horizontal"
            hoverable
            paginator-template="Showing {first} to {last} of {total} operators"
            empty-message="No operators found."
            @page="onPage"
            @sort="onSort"
            @row-click="(e) => openRow(e.data)"
        >
            <template #cell:name="{ row }">
                <span class="ll-who">
                    <b>{{ row.name }}<span v-if="isMe(row)" class="ll-muted"> (you)</span></b>
                    <span class="ll-muted ll-small">{{ row.email }}</span>
                </span>
            </template>

            <template #cell:groups="{ row }">
                <span class="ll-chips">
                    <span v-for="g in row.groups" :key="g" class="ll-chip" :data-tone="g === adminGroup ? 'info' : undefined">{{ g }}</span>
                    <span v-if="!row.groups?.length" class="ll-muted">No group</span>
                </span>
            </template>

            <template #cell:blocked="{ row }">
                <span class="ll-chip" :data-tone="row.blocked ? 'danger' : 'success'">{{ row.blocked ? 'Blocked' : 'Active' }}</span>
            </template>

            <template #cell:actions="{ row }">
                <span class="ll-actions" @click.stop>
                    <ApexButton
                        v-apex-tooltip.top="canUpdate && mayTouch(row) ? 'Edit' : 'View'"
                        :icon="canUpdate && mayTouch(row) ? 'edit' : 'visibility'"
                        icon-only
                        :label="canUpdate && mayTouch(row) ? 'Edit' : 'View'"
                        variant="text"
                        size="sm"
                        rounded
                        severity="secondary"
                        @click="openRow(row)"
                    />
                    <template v-if="canUpdate && mayTouch(row)">
                        <ApexButton v-apex-tooltip.top="'Send set-password email'" icon="key" icon-only label="Send set-password email" variant="text" size="sm" rounded severity="secondary" @click="sendReset(row)" />
                        <ApexButton
                            v-if="!isMe(row)"
                            v-apex-tooltip.top="row.blocked ? 'Unblock' : 'Block'"
                            :icon="row.blocked ? 'lock_open' : 'block'"
                            icon-only
                            :label="row.blocked ? 'Unblock' : 'Block'"
                            variant="text"
                            size="sm"
                            rounded
                            severity="secondary"
                            @click="toggleBlock(row)"
                        />
                    </template>
                    <ApexButton v-if="canDelete && mayTouch(row) && !isMe(row)" v-apex-tooltip.top="'Delete'" icon="delete" icon-only label="Delete" variant="text" size="sm" rounded severity="danger" @click="remove(row)" />
                </span>
            </template>
        </ApexDataTable>
    </div>

    <ApexForm v-model:open="dialogOpen" :schema="schema" :form="form" shell="modal" :actions="!viewing" @submit="save" @cancel="requestClose" />
</template>

<style scoped>
.ll-chips { display: flex; flex-wrap: wrap; gap: 0.3rem; }
</style>
