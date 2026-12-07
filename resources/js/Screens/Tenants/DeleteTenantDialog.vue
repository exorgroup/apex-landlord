<script setup>
/**
 * Delete a tenant for good: its database and scoped database user are dropped and any Stripe
 * subscription is cancelled now (the Stripe customer stays, for invoice history). Typing the
 * tenant's id is the confirmation; the server checks it too.
 */
import { ref, watch } from 'vue';
import { usePostAction } from '../../composables/usePostAction.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    tenant: { type: Object, default: null },          // { id }
});
const emit = defineEmits(['update:open']);
const post = usePostAction();

const typed = ref('');
watch(() => props.open, (open) => { if (open) typed.value = ''; });

function remove() {
    emit('update:open', false);
    post(route('landlord.tenants.destroy', props.tenant.id), {
        method: 'delete',
        data: { confirm: typed.value },
        workingTitle: 'Deleting the tenant and its database…',
        doneTitle: 'Tenant deleted',
        refusedTitle: 'Not deleted',
    });
}
</script>

<template>
    <ApexDialog
        :visible="open"
        eyebrow="Tenant"
        :header="`Delete ${tenant?.id ?? ''}`"
        icon="delete_forever"
        width="30rem"
        modal
        @update:visible="emit('update:open', $event)"
    >
        <p class="ll-del__text">
            This permanently deletes <b>{{ tenant?.id }}</b>: its database, users and content, and its database user.
            Any subscription is cancelled now. <b>This cannot be undone.</b>
        </p>
        <ApexInput v-model="typed" :label="`Type ${tenant?.id ?? ''} to confirm`" autocomplete="off" />
        <div class="ll-del__actions">
            <ApexButton label="Cancel" variant="text" severity="secondary" @click="emit('update:open', false)" />
            <ApexButton label="Delete permanently" icon="delete" severity="danger" :disabled="typed !== tenant?.id" @click="remove" />
        </div>
    </ApexDialog>
</template>

<style scoped>
.ll-del__text { margin: 0 0 1rem; color: var(--fg-default); line-height: 1.5; }
.ll-del__actions { display: flex; justify-content: flex-end; gap: 0.5rem; margin-block-start: 1.25rem; }
</style>
