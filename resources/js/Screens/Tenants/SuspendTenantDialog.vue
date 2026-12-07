<script setup>
/**
 * Suspend a tenant: its workspace is blocked (except billing) and the owner is emailed the
 * reason. Reversible (Reactivate). Inertia's plain form, not Precognition: the suspend route
 * is not precognitive, so a live "validation" request would suspend for real.
 */
import { computed, watch } from 'vue';
import { withRequired } from '../../composables/requiredMarks.js';
import { useForm } from '@inertiajs/vue3';
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    tenant: { type: Object, default: null },          // { id }
    categories: { type: Array, default: () => ['Billing', 'Limits', 'Legal', 'Abuse', 'Other'] },
    rules: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:open']);
const { saveRecord } = useRecordActions();

const form = useForm({ category: null, reason: '' });
watch(() => props.open, (open) => { if (open) { form.reset(); form.clearErrors(); } });

const shown = computed({ get: () => props.open, set: (v) => emit('update:open', v) });

const schema = computed(() => ({
    eyebrow: 'Tenant',
    icon: 'block',
    title: `Suspend ${props.tenant?.id ?? ''}`,
    subtitle: 'The workspace is blocked (billing stays open) and the owner is emailed the reason. You can reactivate it at any time.',
    layout: 'long',
    shell: 'modal',
    submitLabel: 'Suspend tenant',
    sections: [{
        id: 'suspend',
        columns: 1,
        fields: [
            { key: 'category', label: 'Category', type: 'select', rules: props.rules.category, placeholder: 'Choose one', options: props.categories.map((c) => ({ value: c, label: c })) },
            { key: 'reason', label: 'Reason', type: 'textarea', rules: props.rules.reason, rows: 4, help: 'Emailed to the owner as written.' },
        ],
    }],
}));

function save() {
    saveRecord(form, route('landlord.tenants.suspend', props.tenant.id), {
        method: 'post',
        savingTitle: 'Suspending and emailing the owner…',
        savedTitle: 'Tenant suspended',
        onSuccess: () => emit('update:open', false),
    });
}
/* The required marks from each field's rules. */
const markedSchema = computed(() => withRequired(schema.value));
</script>

<template>
    <ApexForm v-model:open="shown" :schema="markedSchema" :form="form" shell="modal" @submit="save" @cancel="shown = false" />
</template>
