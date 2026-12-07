<script setup>
/**
 * Provision a tenant: the database is created, migrated and seeded, the subdomain added, and the
 * owner account made inside it with a one-time password (shown on the tenant page that opens
 * next). Synchronous: the save waits for provisioning. Precognition (the route is precognitive)
 * checks a taken or reserved subdomain as it is typed.
 */
import { computed, watch } from 'vue';
import { withRequired } from '../../composables/requiredMarks.js';
import { useForm } from '@inertiajs/vue3';   // Precognition is built into Inertia's useForm (2.3+)
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    plans: { type: Array, default: () => [] },        // [{ id, name }]
    rules: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:open']);
const { saveRecord } = useRecordActions();

const BLANK = { company_name: '', subdomain: '', plan_id: null, owner_name: '', owner_email: '' };
const form = useForm('post', route('landlord.tenants.store'), { ...BLANK });

/* The subdomain follows the company until the operator types their own. */
const label = (s) => (s || '').toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);
let touched = false;
watch(() => form.company_name, (c) => { if (!touched) form.subdomain = label(c); });
watch(() => form.subdomain, (s) => { if (s !== label(form.company_name)) touched = true; });
watch(() => props.open, (open) => {
    if (!open) return;
    touched = false;
    form.defaults({ ...BLANK, plan_id: props.plans[0]?.id ?? null });
    form.reset();
    form.clearErrors();
});

const shown = computed({ get: () => props.open, set: (v) => emit('update:open', v) });

const schema = computed(() => ({
    eyebrow: 'Tenant',
    icon: 'apartment',
    title: 'New Tenant',
    subtitle: 'Creates the workspace, its database and the owner account.',
    layout: 'long',
    shell: 'modal',
    submitLabel: 'Create tenant',
    sections: [
        {
            id: 'workspace',
            title: 'Workspace',
            icon: 'apartment',
            columns: 2,
            fields: [
                { key: 'company_name', label: 'Company', type: 'text', rules: props.rules.company_name, span: 2 },
                { key: 'subdomain', label: 'Subdomain', type: 'text', rules: props.rules.subdomain, help: 'Lowercase letters, digits and dashes. It is also the tenant id, and cannot change.' },
                { key: 'plan_id', label: 'Plan', type: 'select', rules: props.rules.plan_id, placeholder: 'Choose a plan', options: props.plans.map((p) => ({ value: p.id, label: p.name })) },
            ],
        },
        {
            id: 'owner',
            title: 'Owner',
            icon: 'person',
            columns: 2,
            fields: [
                { key: 'owner_name', label: 'Name', type: 'text', rules: props.rules.owner_name },
                { key: 'owner_email', label: 'Email', type: 'email', rules: props.rules.owner_email, help: 'They sign in with a one-time password you pass on.' },
            ],
        },
    ],
}));

function save() {
    saveRecord(form, route('landlord.tenants.store'), {
        method: 'post',
        savingTitle: 'Creating the workspace and its database…',
        savedTitle: 'Tenant created',
        onSuccess: () => emit('update:open', false),
    });
}
/* The required marks from each field's rules. */
const markedSchema = computed(() => withRequired(schema.value));
</script>

<template>
    <ApexForm v-model:open="shown" :schema="markedSchema" :form="form" shell="modal" @submit="save" @cancel="shown = false" />
</template>
