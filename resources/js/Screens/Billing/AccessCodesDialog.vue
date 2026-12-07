<script setup>
/**
 * A custom plan's private access codes: single-use signup links, each bound to one email, valid
 * 10 days and consumed only on payment. Generate (emails the customer), copy, resend (rotates:
 * a fresh code, the old one revoked) and revoke. The endpoints answer JSON, so this talks to
 * them with axios and reports through the alert.
 */
import { ref, watch } from 'vue';
import axios from 'axios';
import { useApexAlert } from '@exorgroup/apex-ui';

const props = defineProps({
    visible: { type: Boolean, default: false },
    plan: { type: Object, default: null },          // { id, name }
});
const emit = defineEmits(['update:visible']);
const { notify, confirm } = useApexAlert();

const codes = ref([]);
const loading = ref(false);
const email = ref('');
const busy = ref(false);

const TONES = { active: 'success', used: 'info', expired: 'muted', revoked: 'muted' };

async function load() {
    if (!props.plan) return;
    loading.value = true;
    try {
        codes.value = (await axios.get(route('landlord.plans.access-codes.index', props.plan.id))).data.codes ?? [];
    } catch {
        codes.value = [];
        notify({ tone: 'danger', title: 'Could not load the codes' });
    } finally {
        loading.value = false;
    }
}

watch(() => props.visible, (open) => { if (open) { email.value = ''; load(); } }, { immediate: true });

const failure = (e, fallback) => e?.response?.data?.errors?.email?.[0] ?? e?.response?.data?.message ?? fallback;

async function generate() {
    if (busy.value || !email.value.trim()) return;
    busy.value = true;
    try {
        await axios.post(route('landlord.plans.access-codes.store', props.plan.id), { email: email.value.trim() });
        notify({ tone: 'success', title: 'Invite sent', message: `A private signup link was emailed to ${email.value.trim()}.`, autoClose: 3000 });
        email.value = '';
        await load();
    } catch (e) {
        notify({ tone: 'danger', title: 'Not sent', message: failure(e, 'Check the email and try again.') });
    } finally {
        busy.value = false;
    }
}

async function resend(c) {
    try {
        await axios.post(route('landlord.plans.access-codes.resend', c.id));
        notify({ tone: 'success', title: 'New code sent', message: `A fresh code was emailed to ${c.email}; the old one no longer works.`, autoClose: 3000 });
        await load();
    } catch (e) {
        notify({ tone: 'danger', title: 'Not sent', message: failure(e, 'Please try again.') });
    }
}

async function revoke(c) {
    if (!(await confirm({ tone: 'warn', title: `Revoke the code for ${c.email}?`, message: 'The link stops working now.', confirmText: 'Revoke', cancelText: 'Cancel' }))) return;
    try {
        await axios.post(route('landlord.plans.access-codes.revoke', c.id));
        await load();
    } catch (e) {
        notify({ tone: 'danger', title: 'Not revoked', message: failure(e, 'Please try again.') });
    }
}

async function copy(c) {
    try {
        await navigator.clipboard.writeText(c.url);
        notify({ tone: 'success', title: 'Link copied', autoClose: 2000 });
    } catch {
        notify({ tone: 'warn', title: 'Could not copy', message: c.url });
    }
}
</script>

<template>
    <ApexDialog
        :visible="visible"
        eyebrow="Access codes"
        :header="plan?.name ?? ''"
        subtitle="Private, single-use signup links: one email each, valid 10 days, used up only on payment."
        icon="key"
        width="40rem"
        modal
        @update:visible="emit('update:visible', $event)"
    >
        <form class="ll-codes__new" @submit.prevent="generate">
            <ApexInput v-model="email" type="email" label="Customer email" label-placement="hidden" placeholder="customer@company.com" class="ll-codes__email" />
            <ApexButton type="submit" label="Generate & email" icon="send" :loading="busy" :disabled="!email.trim()" />
        </form>

        <p v-if="loading" class="ll-muted ll-small">Loading…</p>
        <p v-else-if="!codes.length" class="ll-muted ll-small ll-codes__empty">No codes yet.</p>
        <ul v-else class="ll-codes">
            <li v-for="c in codes" :key="c.id" class="ll-codes__row">
                <span class="ll-who">
                    <code class="ll-code">{{ c.code }}</code>
                    <span class="ll-muted ll-small">{{ c.email }} · {{ c.used_at ? `used ${c.used_at}` : `expires ${c.expires_at}` }}</span>
                </span>
                <span class="ll-chip ll-cap" :data-tone="TONES[c.status] ?? 'muted'">{{ c.status }}</span>
                <span v-if="c.status === 'active'" class="ll-actions">
                    <ApexButton v-apex-tooltip.top="'Copy the link'" icon="content_copy" icon-only label="Copy the link" variant="text" size="sm" rounded severity="secondary" @click="copy(c)" />
                    <ApexButton v-apex-tooltip.top="'Send a fresh code'" icon="send" icon-only label="Send a fresh code" variant="text" size="sm" rounded severity="secondary" @click="resend(c)" />
                    <ApexButton v-apex-tooltip.top="'Revoke'" icon="block" icon-only label="Revoke" variant="text" size="sm" rounded severity="danger" @click="revoke(c)" />
                </span>
            </li>
        </ul>
    </ApexDialog>
</template>

<style scoped>
.ll-codes__new { display: flex; gap: 0.5rem; align-items: center; margin-block-end: 1rem; }
.ll-codes__email { flex: 1; }
.ll-codes__empty { text-align: center; padding: 1rem 0; }
.ll-codes { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.5rem; max-height: 22rem; overflow: auto; }
.ll-codes__row { display: flex; align-items: center; gap: 0.75rem; padding: 0.6rem 0.75rem; border: 1px solid var(--border-subtle); border-radius: var(--r-md); }
.ll-codes__row .ll-who { flex: 1; min-width: 0; }
.ll-cap { text-transform: capitalize; }
</style>
