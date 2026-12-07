<script setup>
/**
 * Email templates — the copy of the emails the platform sends (D21 reference shape). Edit-only:
 * each key is wired to code, so there is no create or delete. The body is HTML (ApexHTMLEditor);
 * the `{{ token }}` placeholders each template supports are listed beside the editor.
 */
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';   // Precognition is built into Inertia's useForm (2.3+)
import { useCan } from '@apex/autentica';
import { useEditorCss } from '../../composables/useEditorCss.js';
import HtmlField from '../../Components/HtmlField.vue';
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';
import { useServerTable } from '../../composables/useServerTable.js';
import { useRecordDialog } from '../../composables/useRecordDialog.js';

const props = defineProps({
    templates: { type: Object, required: true },       // Laravel paginator
    filters: { type: Object, default: () => ({}) },
    rules: { type: Object, default: () => ({}) },
});

const { can } = useCan();
const editorCss = useEditorCss();
const canUpdate = computed(() => can('landlord_email_templates', 'update'));
const { saveRecord } = useRecordActions();

const columns = [
    { field: 'name', header: 'Template', sortable: true, minWidth: '16rem' },
    { field: 'subject', header: 'Subject', sortable: true, minWidth: '18rem' },
    { field: 'variables', header: 'Placeholders', minWidth: '10rem' },
    { field: 'actions', header: '', minWidth: '4rem', frozen: true, alignFrozen: 'right', fixed: true },
];

const { search, rows, first, sortField, sortOrder, onPage, onSort } = useServerTable('landlord.email-templates.index', () => props.templates, props.filters, 'name');

const BLANK = { subject: '', body: '' };
const { editing, viewing, openRow, requestClose, dialogOpen, field, close } = useRecordDialog({
    form: () => form, blank: BLANK, canUpdate, noun: 'template',
});

const form = useForm('put', () => (editing.value ? route('landlord.email-templates.update', editing.value.id) : ''), { ...BLANK });

/* Always present: `{{ app }}` (the app's name) is supplied for every template. */
const tokens = computed(() => [{ token: 'app', label: 'The app’s name' }, ...(editing.value?.variables ?? [])]);

const tokenText = (token) => `{{ ${token} }}`;

const schema = computed(() => ({
    eyebrow: 'Email template',
    icon: 'mail',
    title: viewing.value ? 'Email Template' : 'Edit Email Template',
    subtitle: editing.value?.name,
    layout: 'long',
    shell: 'modal',
    sections: [{
        id: 'template',
        title: 'Message',
        icon: 'mail',
        columns: 1,
        fields: [
            { key: 'subject', label: 'Subject', type: 'text', rules: props.rules.subject },
            { key: 'body', label: 'Body', type: 'html', rules: props.rules.body, props: { minHeight: '320px', css: editorCss } },
        ].map(field),
    }],
}));

function save() {
    saveRecord(form, route('landlord.email-templates.update', editing.value.id), {
        method: 'put',
        savedTitle: 'Template saved',
        onSuccess: close,
    });
}
</script>

<template>
    <div class="ll-card">
        <div class="ll-bar">
            <ApexInput v-model="search" class="ll-search" placeholder="Search name, key or subject" leading-icon="search" clearable aria-label="Search templates" />
        </div>

        <ApexDataTable
            :value="templates.data"
            :columns="columns"
            data-key="id"
            lazy
            paginator
            :rows="rows"
            :first="first"
            :total-records="templates.total"
            :rows-per-page-options="[10, 25, 50]"
            :sort-field="sortField"
            :sort-order="sortOrder"
            grid-lines="horizontal"
            hoverable
            paginator-template="Showing {first} to {last} of {total} templates"
            empty-message="No templates."
            @page="onPage"
            @sort="onSort"
            @row-click="(e) => openRow(e.data)"
        >
            <template #cell:name="{ row }">
                <span class="ll-who"><b>{{ row.name }}</b><code class="ll-key">{{ row.key }}</code></span>
            </template>

            <template #cell:variables="{ row }">
                <span class="ll-muted">{{ (row.variables?.length ?? 0) + 1 }}</span>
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
                </span>
            </template>
        </ApexDataTable>
    </div>

    <ApexForm v-model:open="dialogOpen" :schema="schema" :form="form" shell="modal" :actions="!viewing" @submit="save" @cancel="requestClose">
        <template #field-body="{ field, value, error, update, blur }">
            <HtmlField :field="field" :value="value" :error="error" @update="update" @blur="blur" />
        </template>
        <template #section-aside-template>
            <div class="ll-tokens">
                <p class="ll-tokens__title">Placeholders</p>
                <p class="ll-muted ll-small">Type these in the subject or body; each is replaced when the email is sent.</p>
                <ul>
                    <li v-for="t in tokens" :key="t.token"><code class="ll-code">{{ tokenText(t.token) }}</code><span class="ll-muted ll-small">{{ t.label }}</span></li>
                </ul>
            </div>
        </template>
    </ApexForm>
</template>

<style scoped>
.ll-tokens__title { margin: 0 0 0.25rem; font-weight: 600; color: var(--fg-default); }
.ll-tokens ul { list-style: none; margin: 0.75rem 0 0; padding: 0; display: grid; gap: 0.6rem; }
.ll-tokens li { display: flex; flex-direction: column; gap: 0.1rem; }
.ll-tokens code { font-size: var(--t-sm); }
</style>
