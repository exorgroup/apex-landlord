<script setup>
/**
 * Settings — one tab per registered settings section (`landlord.settings.sections`): the
 * package's Platform tab, plus the host's own (e.g. Pando's tenant Security and Media baseline).
 * The server sends each tab's fields as ApexForm definitions; one form saves every tab.
 */
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';   // Precognition is built into Inertia's useForm (2.3+)
import { useCan } from '@apex/autentica';
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';
import { markRequired } from '../../composables/requiredMarks.js';

const props = defineProps({
    sections: { type: Array, default: () => [] },   // [{ key, label, icon, description, fields[] }]
    values: { type: Object, default: () => ({}) },
});

const { can } = useCan();
const readonly = computed(() => !can('landlord_settings', 'update'));
const { saveRecord } = useRecordActions();

const form = useForm('put', () => route('landlord.settings.update'), { ...props.values });

/* Required (the asterisk) when its rules say so; read-only text without update permission. */
const mark = (f) => (readonly.value ? { ...f, readonly: true } : markRequired(f));

const schema = computed(() => ({
    layout: 'tabs',
    shell: 'page',
    submitLabel: 'Save settings',
    sections: props.sections.map((s) => ({
        id: s.key,
        title: s.label,
        icon: s.icon,
        subtitle: s.description || undefined,
        columns: 2,
        fields: s.fields.map(mark),
    })),
}));

function save() {
    saveRecord(form, route('landlord.settings.update'), { method: 'put', savedTitle: 'Settings saved' });
}
</script>

<template>
    <ApexForm :schema="schema" :form="form" shell="page" :actions="!readonly" @submit="save" @cancel="form.reset()" />
</template>
