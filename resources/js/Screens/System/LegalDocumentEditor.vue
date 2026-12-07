<script setup>
/**
 * One legal document in a full page (a long text: too big for a modal — CLAUDE.md §6.4). Saving
 * with the SAME version corrects the published text in place; a NEW version publishes it as the
 * current one (the old version is kept). The version's uniqueness is checked by Precognition.
 */
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { useForm } from '@inertiajs/vue3';   // Precognition is built into Inertia's useForm (2.3+)
import { useApexAlert } from '@exorgroup/apex-ui';
import { useCan } from '@apex/autentica';
import { useEditorCss } from '../../composables/useEditorCss.js';
import HtmlField from '../../Components/HtmlField.vue';
import { markRequired } from '../../composables/requiredMarks.js';
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';

const props = defineProps({
    doc: { type: Object, required: true },   // { key, label, title, version, effective_date, body, public_path, published }
    rules: { type: Object, default: () => ({}) },
});

const { can } = useCan();
const editorCss = useEditorCss();
const readonly = computed(() => !can('landlord_legal', 'update'));
const { saveRecord } = useRecordActions();
const { confirm } = useApexAlert();

const form = useForm('post', route('landlord.legal.save', props.doc.key), {
    title: props.doc.title ?? '',
    version: props.doc.version ?? '',
    effective_date: props.doc.effective_date ?? null,
    body: props.doc.body ?? '',
});

/* Never published, or a new version string: saving publishes it. */
const newVersion = computed(() => !props.doc.published || form.version !== props.doc.version);

/* Read-only for a viewer; otherwise marked required (the asterisk) when the server rules say so. */
const mark = (f) => (readonly.value ? { ...f, readonly: true } : markRequired(f));

const schema = computed(() => ({
    title: props.doc.label,
    subtitle: newVersion.value
        ? `Saving publishes version ${form.version || '…'} as the current ${props.doc.label}.`
        : `Saving corrects version ${props.doc.version} in place. Change the version to publish a new one.`,
    layout: 'long',
    shell: 'page',
    sections: [
        {
            id: 'details',
            title: 'Details',
            icon: 'gavel',
            columns: 3,
            fields: [
                { key: 'title', label: 'Title', type: 'text', rules: props.rules.title },
                { key: 'version', label: 'Version', type: 'text', rules: props.rules.version, help: 'e.g. 1.1' },
                { key: 'effective_date', label: 'Effective from', type: 'date', rules: props.rules.effective_date },
            ].map(mark),
        },
        {
            id: 'text',
            title: 'Text',
            icon: 'article',
            columns: 1,
            fields: [
                { key: 'body', label: 'Document', type: 'html', rules: props.rules.body, props: { minHeight: '480px', css: editorCss } },
            ].map(mark),
        },
    ],
}));

function save() {
    saveRecord(form, route('landlord.legal.save', props.doc.key), {
        method: 'post',
        savedTitle: newVersion.value ? `Version ${form.version} published` : 'Document saved',
    });
}

async function cancel() {
    if (form.isDirty && !(await confirm({
        tone: 'warn', title: 'Discard changes?', message: `What you changed in the ${props.doc.label} has not been saved.`,
        confirmText: 'Discard', cancelText: 'Keep editing',
    }))) return;
    router.visit(route('landlord.legal.index'));
}
</script>

<template>
    <ApexForm :schema="schema" :form="form" shell="page" :actions="!readonly" @submit="save" @cancel="cancel">
        <template #field-body="{ field, value, error, update, blur }">
            <HtmlField :field="field" :value="value" :error="error" @update="update" @blur="blur" />
        </template>
    </ApexForm>
</template>
