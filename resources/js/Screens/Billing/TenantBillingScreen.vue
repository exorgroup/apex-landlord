<script setup>
/**
 * The tenant's own Billing page (in the tenant app): its plan and limits, the billing details
 * Stripe Tax uses, how much of each resource it has (the owner can change it), and its invoices.
 * Reachable while the workspace is suspended, so it says why.
 *
 *   - Only the owner (`canManage`) sees details, resources and invoices.
 *   - Changing a resource shows the cost first (a server preview, as Stripe will bill it):
 *     increases are charged now, prorated; reductions apply at the next renewal. Without a
 *     subscription, confirming goes to Stripe Checkout.
 *   - Every text goes through `landlordT` with Pando's `billing.index.*` keys, so a host's
 *     wording (per-tenant overrides) carries over.
 *
 * Inertia's plain form for the details: the route is not precognitive.
 */
import { computed, reactive, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';
import { usePostAction } from '../../composables/usePostAction.js';
import { useMoney } from '../../composables/useMoney.js';
import { landlordT as t } from '../../plugin.js';

const props = defineProps({
    plan: { type: Object, default: () => ({}) },          // { name, status, limits, features, storage_unit, storage_key, labels }
    billing: { type: Object, default: () => ({}) },       // { status, on_grace_period, ends_at, country, vat_number, invoices[] }
    resources: { type: Object, default: null },           // { cycle, has_subscription, resources[{ key, label, unit, addonable, included, used, allocated, min, max, pending, next_unit_price }] }
    canManage: { type: Boolean, default: false },
    suspended: { type: Boolean, default: false },
    suspendedReason: { type: String, default: null },
    checkoutNotice: { type: String, default: null },
    countries: { type: Array, default: () => [] },
    rules: { type: Object, default: () => ({}) },
});

const { money } = useMoney();
const { saveRecord } = useRecordActions();
const post = usePostAction();

/* ── the plan ── */
const STATUS_TONE = { active: 'success', trialing: 'success', paid: 'success', past_due: 'warn', unpaid: 'danger', canceled: 'muted', none: 'muted' };
const statusLabel = (s) => (!s || s === 'none'
    ? t('billing.index.status_none', 'Not subscribed')
    : s.charAt(0).toUpperCase() + s.slice(1).replaceAll('_', ' '));
const limitLabel = (key) => props.plan.labels?.[key] ?? key.charAt(0).toUpperCase() + key.slice(1);
const limitValue = (key, v) => (v == null ? t('billing.index.unlimited', 'Unlimited') : (key === props.plan.storage_key ? `${v} ${props.plan.storage_unit}` : v));
const limits = computed(() => Object.entries(props.plan.limits ?? {}));

/* ── billing details ── */
const details = useForm({ country: props.billing.country ?? null, vat_number: props.billing.vat_number ?? '' });
const detailsSchema = computed(() => ({
    layout: 'long',
    shell: 'page',
    submitLabel: t('billing.index.save_details', 'Save details'),
    sections: [{
        id: 'details',
        columns: 2,
        fields: [
            { key: 'country', label: t('billing.index.country_label', 'Country'), type: 'select', rules: props.rules.country, options: props.countries, filter: true, placeholder: t('billing.index.country_placeholder', 'Choose a country') },
            { key: 'vat_number', label: t('billing.index.vat_label', 'VAT number (optional)'), type: 'text', rules: props.rules.vat_number, placeholder: t('billing.index.vat_placeholder', 'e.g. MT12345678') },
        ],
    }],
}));
function saveDetails() {
    saveRecord(details, route('billing.update'), { method: 'put', savedTitle: t('billing.index.details_saved', 'Billing details saved') });
}

/* ── resources ── */
const rows = computed(() => props.resources?.resources ?? []);
const changeable = computed(() => rows.value.filter((r) => r.addonable && r.allocated !== null));
const fixed = computed(() => rows.value.filter((r) => !r.addonable || r.allocated === null));
const targets = reactive(Object.fromEntries(changeable.value.map((r) => [r.key, r.allocated])));
const changed = computed(() => changeable.value.some((r) => targets[r.key] !== r.allocated));
const unitOf = (r) => (r.key === props.plan.storage_key ? ` ${props.plan.storage_unit}` : '');

const preview = ref(null);
const previewing = ref(false);
let timer = null;
watch(targets, () => {
    clearTimeout(timer);
    if (!changed.value) { preview.value = null; return; }
    timer = setTimeout(async () => {
        previewing.value = true;
        try {
            preview.value = (await axios.post(route('billing.resources.preview'), { targets: { ...targets } })).data;
        } catch {
            preview.value = null;
        } finally {
            previewing.value = false;
        }
    }, 400);
}, { deep: true });

function applyResources() {
    const subscribed = props.resources?.has_subscription;
    post(route('billing.resources.update'), {
        data: { targets: { ...targets } },
        confirm: subscribed
            ? {
                tone: 'info',
                title: t('billing.index.confirm_title', 'Change your resources?'),
                message: preview.value?.charge > 0
                    ? t('billing.index.confirm_charge', ':amount is charged now (before VAT); reductions apply at your next renewal.', { amount: money(preview.value.charge) })
                    : t('billing.index.confirm_nocharge', 'Nothing is charged now; reductions apply at your next renewal.'),
                confirmText: t('billing.index.confirm_changes', 'Confirm changes'),
                cancelText: t('billing.index.cancel', 'Cancel'),
            }
            : undefined,
        workingTitle: subscribed ? t('billing.index.applying', 'Updating…') : t('billing.index.to_checkout', 'Opening secure checkout…'),
        doneTitle: t('billing.index.resources_updated', 'Resources updated'),
        refusedTitle: t('billing.index.not_updated', 'Not updated'),
    });
}

/* ── invoices ── */
const invoiceColumns = [
    { field: 'number', header: t('billing.index.col_number', 'Number'), minWidth: '9rem' },
    { field: 'date', header: t('billing.index.col_date', 'Date'), minWidth: '8rem' },
    { field: 'total', header: t('billing.index.col_total', 'Total'), minWidth: '7rem', align: 'right' },
    { field: 'status', header: t('billing.index.col_status', 'Status'), minWidth: '7rem' },
    { field: 'links', header: '', minWidth: '8rem', align: 'right' },
];
</script>

<template>
    <div class="ll-tb">
        <ApexMessage v-if="suspended" severity="error" :closable="false">
            <b>{{ t('billing.index.suspended_title', 'Workspace suspended') }}.</b>
            {{ suspendedReason || t('billing.index.suspended_default', 'Your workspace has been suspended. Please contact us to restore access.') }}
        </ApexMessage>
        <ApexMessage v-if="checkoutNotice" severity="warn" :closable="false">{{ checkoutNotice }}</ApexMessage>

        <div class="ll-tb__grid">
            <section class="ll-card">
                <h2 class="ll-tb__h">{{ t('billing.index.plan_title', 'Your plan') }}</h2>
                <dl class="ll-tb__dl">
                    <dt>{{ t('billing.index.plan_label', 'Plan') }}</dt><dd>{{ plan.name || '—' }}</dd>
                    <dt>{{ t('billing.index.status_label', 'Status') }}</dt>
                    <dd><span class="ll-chip" :data-tone="STATUS_TONE[plan.status] ?? 'muted'">{{ statusLabel(plan.status) }}</span></dd>
                    <template v-if="billing.on_grace_period">
                        <dt>{{ t('billing.index.ends_label', 'Ends') }}</dt><dd>{{ billing.ends_at }}</dd>
                    </template>
                    <template v-for="[key, value] in limits" :key="key">
                        <dt>{{ limitLabel(key) }}</dt><dd>{{ limitValue(key, value) }}</dd>
                    </template>
                </dl>
            </section>

            <section v-if="canManage" class="ll-card">
                <h2 class="ll-tb__h">{{ t('billing.index.details_title', 'Billing details') }}</h2>
                <p class="ll-muted ll-small">{{ t('billing.index.details_sub', 'Used to calculate VAT. EU businesses with a valid VAT number are reverse-charged.') }}</p>
                <ApexForm :schema="detailsSchema" :form="details" shell="page" class="ll-tb__form" @submit="saveDetails">
                    <!-- Save only: on a page there is nothing to cancel back to. -->
                    <template #actions="{ submit, processing }">
                        <ApexButton icon="check" :label="t('billing.index.save_details', 'Save details')" :loading="processing" @click="submit" />
                    </template>
                </ApexForm>
            </section>
        </div>

        <section v-if="canManage && changeable.length" class="ll-card">
            <h2 class="ll-tb__h">{{ t('billing.index.resources_title', 'Manage resources') }}</h2>
            <p class="ll-muted ll-small">
                {{ resources.has_subscription
                    ? t('billing.index.resources_sub_sub', 'Add capacity any time: charged now, prorated. Reductions apply at your next renewal (:cycle billing). To go below what is in use, delete some first.', { cycle: resources.cycle })
                    : t('billing.index.resources_sub_nosub', 'Add capacity any time: you check out securely with Stripe to start paying for the extra. What your plan includes stays free.') }}
            </p>

            <div class="ll-tb__res">
                <div class="ll-tb__res-head ll-muted ll-small">
                    <span>{{ t('billing.index.col_resource', 'Resource') }}</span>
                    <span>{{ t('billing.index.col_included', 'Included') }}</span>
                    <span>{{ t('billing.index.col_in_use', 'In use') }}</span>
                    <span>{{ t('billing.index.col_allocated', 'You have') }}</span>
                    <span>{{ t('billing.index.col_change_to', 'Change to') }}</span>
                </div>
                <div v-for="r in changeable" :key="r.key" class="ll-tb__res-row">
                    <b>{{ r.label }}</b>
                    <span>{{ r.included ?? '∞' }}{{ unitOf(r) }}</span>
                    <span>{{ r.used }}{{ unitOf(r) }}</span>
                    <span>
                        {{ r.allocated }}{{ unitOf(r) }}
                        <span v-if="r.pending != null" class="ll-chip" data-tone="info">{{ t('billing.index.at_renewal', ':qty at renewal', { qty: r.pending }) }}</span>
                    </span>
                    <span class="ll-tb__step">
                        <ApexStepper v-model="targets[r.key]" :min="r.min" :max="r.max ?? undefined" :label="`${r.label}: ${t('billing.index.col_change_to', 'Change to')}`" label-placement="hidden" />
                        <span v-if="r.next_unit_price" class="ll-muted ll-small">{{ money(r.next_unit_price) }} {{ t('billing.index.each', 'each') }}</span>
                    </span>
                </div>
                <div v-for="r in fixed" :key="r.key" class="ll-tb__res-row ll-muted">
                    <b>{{ r.label }}</b>
                    <span>{{ r.included ?? '∞' }}{{ unitOf(r) }}</span>
                    <span>{{ r.used }}{{ unitOf(r) }}</span>
                    <span>{{ r.allocated ?? t('billing.index.unlimited', 'Unlimited') }}</span>
                    <span class="ll-small">{{ t('billing.index.contact_us', 'Contact us to change') }}</span>
                </div>
            </div>

            <div class="ll-tb__foot">
                <span class="ll-small">
                    <template v-if="previewing">{{ t('billing.index.calculating', 'Working out the cost…') }}</template>
                    <template v-else-if="preview">
                        <span v-if="preview.charge > 0"><b>{{ money(preview.charge) }}</b> {{ t('billing.index.charged_now', 'charged now') }} <span class="ll-muted">{{ t('billing.index.excl_vat', '(before VAT)') }}</span></span>
                        <span v-else>{{ t('billing.index.no_charge_now', 'Nothing to pay now') }}</span>
                        <span v-if="preview.scheduled?.length" class="ll-muted"> · {{ t('billing.index.reductions_from', 'reductions from :date', { date: preview.renewal_date }) }}</span>
                    </template>
                    <span v-else-if="changed" class="ll-muted">{{ t('billing.index.adjust_then_confirm', 'Adjust the numbers, then confirm.') }}</span>
                </span>
                <ApexButton
                    :label="resources.has_subscription ? t('billing.index.confirm_changes', 'Confirm changes') : t('billing.index.continue_checkout', 'Continue to checkout')"
                    :icon="resources.has_subscription ? 'check' : 'open_in_new'"
                    :disabled="!changed"
                    @click="applyResources"
                />
            </div>
        </section>

        <section v-if="canManage" class="ll-card">
            <h2 class="ll-tb__h">{{ t('billing.index.invoices_title', 'Invoices') }}</h2>
            <ApexDataTable :value="billing.invoices ?? []" :columns="invoiceColumns" data-key="number" grid-lines="horizontal" :empty-message="t('billing.index.no_invoices', 'No invoices yet.')">
                <template #cell:number="{ row }"><code class="ll-code">{{ row.number ?? '—' }}</code></template>
                <template #cell:total="{ row }">{{ money(row.total) }}</template>
                <template #cell:status="{ row }"><span class="ll-chip" :data-tone="STATUS_TONE[row.status] ?? 'muted'">{{ statusLabel(row.status) }}</span></template>
                <template #cell:links="{ row }">
                    <span class="ll-actions">
                        <ApexButton v-if="row.url" :label="t('billing.index.view_link', 'View')" variant="text" size="sm" :href="row.url" target="_blank" />
                        <ApexButton v-if="row.pdf" label="PDF" variant="text" size="sm" :href="row.pdf" target="_blank" />
                    </span>
                </template>
            </ApexDataTable>
        </section>
    </div>
</template>

<style scoped>
.ll-tb { display: grid; gap: 1rem; }
.ll-tb__grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(22rem, 1fr)); gap: 1rem; }
.ll-tb__h { margin: 0 0 0.35rem; font-size: var(--t-md); font-weight: 600; color: var(--fg-default); }
.ll-tb__dl { display: grid; grid-template-columns: max-content 1fr; gap: 0.5rem 1.25rem; margin: 0.75rem 0 0; font-size: var(--t-sm); }
.ll-tb__dl dt { color: var(--fg-muted); }
.ll-tb__dl dd { margin: 0; color: var(--fg-default); }
.ll-tb__form { margin-block-start: 0.5rem; }
.ll-tb__form :deep(.apex-form__panel) { box-shadow: none; border: 0; padding: 0; background: transparent; }
.ll-tb__res { display: grid; margin-block-start: 0.75rem; font-size: var(--t-sm); }
.ll-tb__res-head, .ll-tb__res-row { display: grid; grid-template-columns: 1.4fr 0.8fr 0.8fr 1fr 1.6fr; align-items: center; gap: 0.75rem; padding: 0.55rem 0; }
.ll-tb__res-row { border-block-start: 1px solid var(--border-subtle); color: var(--fg-default); }
.ll-tb__res-row.ll-muted { color: var(--fg-muted); }
.ll-tb__step { display: flex; align-items: center; gap: 0.6rem; }
.ll-tb__foot { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-block-start: 0.75rem; padding-block-start: 0.75rem; border-block-start: 1px solid var(--border-subtle); }
</style>
