<script setup>
/**
 * One tenant: what it is (account, database), what it uses, its licence and billing, who is in
 * it (sign in as any of them, in a new tab), the Terms it accepted, and the host's own tabs.
 * Actions: subscribe / change / cancel / resume, suspend / reactivate, delete.
 *
 * Right after provisioning the page shows the owner's one-time password (a notice, until it is
 * closed): it is never stored, so this is the only time anyone sees it.
 *
 * A host tab's data is shown as a plain list; a host renders its own with the `tab-<key>` slot.
 */
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useApexAlert } from '@exorgroup/apex-ui';
import { useCan } from '@apex/autentica';
import { usePostAction } from '../../composables/usePostAction.js';
import SubscribeTenantDialog from './SubscribeTenantDialog.vue';
import SuspendTenantDialog from './SuspendTenantDialog.vue';
import DeleteTenantDialog from './DeleteTenantDialog.vue';

const props = defineProps({
    tenant: { type: Object, required: true },            // { id, company, billing_email, domains[], created_at, db_name, db_username }
    licence: { type: Object, default: () => ({}) },       // { state, grace_ends_at, automatic_suspension, report_email }
    suspension: { type: Object, default: () => ({ suspended: false }) },
    db: { type: Object, default: () => ({ ok: false }) }, // counts per landlord.resources key + migrations, tables, ok
    resourceLabels: { type: Object, default: () => ({}) },
    users: { type: Array, default: () => [] },            // [{ id, name, email, roles[] }]
    termsAcceptances: { type: Array, default: () => [] },
    plans: { type: Array, default: () => [] },
    subscription: { type: Object, default: null },        // { status, plan, cycle, on_grace_period, canceled, ends_at, addons[] }
    tabs: { type: Array, default: () => [] },             // [{ key, label, data, error }]
    coupons: { type: Array, default: () => [] },
    countries: { type: Array, default: () => [] },
    rules: { type: Object, default: () => ({}) },         // { suspend, subscribe }
    suspendCategories: { type: Array, default: undefined },
});

const RESOURCE = 'landlord_tenants';
const { can, canCustom } = useCan();
const canSuspend = computed(() => canCustom(RESOURCE, 'suspend'));
const canBill = computed(() => canCustom(RESOURCE, 'bill'));
const canImpersonate = computed(() => canCustom(RESOURCE, 'impersonate'));
const canUpdate = computed(() => can(RESOURCE, 'update'));
const canDelete = computed(() => can(RESOURCE, 'delete'));

const page = usePage();
const { notify } = useApexAlert();
const post = usePostAction();

/* ── the owner's one-time password, once ──
   On the page, not in an alert: the save's own report is still open when this page arrives, and
   the notice has to stay until the operator has copied it. */
const otp = ref(page.props.landlordOwnerPassword ?? null);
async function copyOtp() {
    try {
        await navigator.clipboard.writeText(otp.value.password);
        notify({ tone: 'success', title: 'Password copied', autoClose: 2000 });
    } catch {
        notify({ tone: 'warn', title: 'Could not copy', message: otp.value.password });
    }
}

/* ── what the page shows ── */
const counts = computed(() => Object.entries(props.db)
    .filter(([key]) => !['ok', 'migrations', 'tables'].includes(key))
    .map(([key, value]) => ({ key, label: props.resourceLabels[key] ?? key.charAt(0).toUpperCase() + key.slice(1), value })));

const LICENCE = {
    active: { label: 'Paid up', tone: 'success' },
    grace: { label: 'Payment due', tone: 'warn' },
    lapsed: { label: 'Unpaid', tone: 'danger' },
};
const licence = computed(() => LICENCE[props.licence.state] ?? { label: props.licence.state ?? 'Unknown', tone: 'muted' });
const date = (iso) => (iso ? new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : '—');

const subStatus = computed(() => {
    const s = props.subscription;
    if (!s) return null;
    if (s.on_grace_period) return { label: `Cancels ${s.ends_at}`, tone: 'warn' };

    return { label: s.status.charAt(0).toUpperCase() + s.status.slice(1).replaceAll('_', ' '), tone: s.status === 'active' ? 'success' : 'warn' };
});

/* ── actions ── */
const subscribing = ref(false);
const suspending = ref(false);
const deleting = ref(false);

function cancelSubscription() {
    post(route('landlord.tenants.cancel', props.tenant.id), {
        confirm: { tone: 'warn', title: 'Cancel the subscription?', message: 'It stays active to the end of the billing period, then ends. It can be resumed until then.', confirmText: 'Cancel subscription', cancelText: 'Keep it' },
        workingTitle: 'Cancelling…',
        doneTitle: 'Subscription cancelling',
        refusedTitle: 'Not cancelled',
    });
}

function resumeSubscription() {
    post(route('landlord.tenants.resume', props.tenant.id), { workingTitle: 'Resuming…', doneTitle: 'Subscription resumed', refusedTitle: 'Not resumed' });
}

function reactivate() {
    post(route('landlord.tenants.unsuspend', props.tenant.id), {
        confirm: { tone: 'info', title: `Reactivate ${props.tenant.id}?`, message: 'Access is restored and the owner is emailed.', confirmText: 'Reactivate', cancelText: 'Cancel' },
        workingTitle: 'Reactivating…',
        doneTitle: 'Tenant reactivated',
        refusedTitle: 'Not reactivated',
    });
}

const reportEmail = ref(props.licence.report_email ?? '');
function saveReportEmail() {
    post(route('landlord.tenants.report-email', props.tenant.id), {
        method: 'put',
        data: { report_email: reportEmail.value },
        workingTitle: 'Saving…',
        doneTitle: 'Report email saved',
        refusedTitle: 'Not saved',
    });
}

const impersonateUrl = (user) => route('landlord.tenants.impersonate', { tenant: props.tenant.id, user: user.id });

/* A host tab's data, when the host renders nothing of its own: scalars as label/value rows. */
const tabRows = (data) => Object.entries(data ?? {}).filter(([, v]) => v === null || ['string', 'number', 'boolean'].includes(typeof v));
const userColumns = [
    { field: 'name', header: 'Name', minWidth: '12rem' },
    { field: 'email', header: 'Email', minWidth: '14rem' },
    { field: 'roles', header: 'Roles', minWidth: '10rem' },
    { field: 'actions', header: '', minWidth: '8rem', align: 'right' },
];
const termsColumns = [
    { field: 'accepted_at', header: 'Accepted', minWidth: '10rem' },
    { field: 'email', header: 'Email', minWidth: '14rem' },
    { field: 'version', header: 'Version', minWidth: '6rem' },
    { field: 'ip_address', header: 'IP address', minWidth: '9rem' },
];
</script>

<template>
    <header class="ll-td__head">
        <div>
            <h1 class="ll-td__title">{{ tenant.company || tenant.id }}</h1>
            <p class="ll-muted">
                <code class="ll-key">{{ tenant.id }}</code>
                <span v-if="tenant.domains?.length"> · {{ tenant.domains.join(', ') }}</span>
                <span v-if="tenant.created_at"> · since {{ tenant.created_at }}</span>
            </p>
        </div>
        <div class="ll-td__chips">
            <span class="ll-chip" :data-tone="db.ok ? 'success' : 'warn'">{{ db.ok ? 'Provisioned' : 'Unreachable' }}</span>
            <span v-if="suspension.suspended" class="ll-chip" data-tone="danger">Suspended</span>
            <span class="ll-chip" :data-tone="licence.tone">{{ licence.label }}</span>
        </div>
    </header>

    <ApexMessage v-if="otp" severity="success" class="ll-td__otp" closable @close="otp = null">
        <div class="ll-td__otp-body">
            <span>
                Give the owner (<b>{{ otp.email }}</b>) this one-time password. It is shown only now:
                <code class="ll-code ll-td__otp-code">{{ otp.password }}</code>
            </span>
            <ApexButton label="Copy" icon="content_copy" size="sm" variant="outlined" @click="copyOtp" />
        </div>
    </ApexMessage>

    <div v-if="counts.length" class="ll-td__stats">
        <div v-for="c in counts" :key="c.key" class="ll-card ll-td__stat">
            <span class="ll-td__stat-label">{{ c.label }}</span>
            <b>{{ db.ok ? (c.value ?? '—') : '—' }}</b>
        </div>
    </div>

    <div class="ll-td__grid">
        <section class="ll-card ll-td__card">
            <header class="ll-td__hd">
                <div><h2 class="ll-td__h">Account</h2><p class="ll-td__sub">Workspace identity</p></div>
            </header>
            <dl class="ll-td__dl">
                <dt>Tenant id</dt><dd><code class="ll-code">{{ tenant.id }}</code></dd>
                <dt>Subdomain</dt><dd>{{ tenant.domains?.join(', ') || '—' }}</dd>
                <dt>Billing email</dt><dd>{{ tenant.billing_email || '—' }}</dd>
                <dt>Created</dt><dd>{{ tenant.created_at || '—' }}</dd>
            </dl>
        </section>

        <section class="ll-card ll-td__card">
            <header class="ll-td__hd">
                <div><h2 class="ll-td__h">Database</h2><p class="ll-td__sub">Its own database and database user</p></div>
            </header>
            <dl class="ll-td__dl">
                <dt>Database</dt><dd><code class="ll-code">{{ tenant.db_name }}</code></dd>
                <dt>Database user</dt><dd><code class="ll-code">{{ tenant.db_username || '—' }}</code></dd>
                <dt>Tables</dt><dd>{{ db.ok ? db.tables : '—' }}</dd>
                <dt>Migrations run</dt><dd>{{ db.ok ? db.migrations : '—' }}</dd>
            </dl>
        </section>
    </div>

    <section class="ll-card ll-td__card">
        <header class="ll-td__hd">
            <div>
                <h2 class="ll-td__h">Users</h2>
                <p class="ll-td__sub">Accounts in this workspace{{ canImpersonate && db.ok ? ': open it as any of them (in a new tab).' : '.' }}</p>
            </div>
        </header>
        <ApexDataTable :value="users" :columns="userColumns" data-key="id" grid-lines="horizontal" empty-message="No users in this workspace.">
            <template #cell:name="{ row }"><b>{{ row.name }}</b></template>
            <template #cell:roles="{ row }">{{ row.roles?.length ? row.roles.join(', ') : '—' }}</template>
            <template #cell:actions="{ row }">
                <ApexButton v-if="canImpersonate && db.ok" label="Sign in as" icon="login" size="sm" variant="outlined" severity="secondary" :href="impersonateUrl(row)" target="_blank" />
            </template>
        </ApexDataTable>
    </section>

    <section class="ll-card ll-td__card">
        <header class="ll-td__hd">
            <div><h2 class="ll-td__h">Terms &amp; Conditions</h2><p class="ll-td__sub">Accepted at signup: who accepted, when, and which version.</p></div>
        </header>
        <ApexDataTable :value="termsAcceptances" :columns="termsColumns" data-key="accepted_at" grid-lines="horizontal" empty-message="No acceptance on record.">
            <template #cell:accepted_at="{ row }"><b>{{ row.accepted_at }}</b></template>
            <template #cell:version="{ row }">v{{ row.version }}</template>
            <template #cell:ip_address="{ row }"><span :class="{ 'll-muted': !row.ip_address }">{{ row.ip_address || '—' }}</span></template>
        </ApexDataTable>
    </section>

    <section v-for="tab in tabs" :key="tab.key" class="ll-card ll-td__card">
        <header class="ll-td__hd"><div><h2 class="ll-td__h">{{ tab.label }}</h2></div></header>
        <p v-if="tab.error" class="ll-muted">{{ tab.error }}</p>
        <slot v-else :name="`tab-${tab.key}`" :data="tab.data" :tenant="tenant">
            <dl class="ll-td__dl">
                <template v-for="[k, v] in tabRows(tab.data)" :key="k"><dt>{{ k }}</dt><dd>{{ v ?? '—' }}</dd></template>
            </dl>
        </slot>
    </section>

    <section class="ll-card ll-td__card">
        <header class="ll-td__hd">
            <div>
                <h2 class="ll-td__h">Billing <span v-if="subStatus" class="ll-chip" :data-tone="subStatus.tone">{{ subStatus.label }}</span></h2>
                <p class="ll-td__sub">Subscription, plan and quantities (Stripe).</p>
            </div>
            <div v-if="canBill" class="ll-td__act">
                <ApexButton v-if="subscription?.on_grace_period" label="Resume" icon="replay" size="sm" variant="outlined" @click="resumeSubscription" />
                <ApexButton v-else-if="subscription" label="Cancel" icon="cancel" size="sm" variant="outlined" severity="danger" @click="cancelSubscription" />
                <ApexButton :label="subscription ? 'Change plan' : 'Subscribe'" icon="credit_card" size="sm" @click="subscribing = true" />
            </div>
        </header>
        <dl v-if="subscription" class="ll-td__dl">
            <dt>Plan</dt><dd>{{ subscription.plan }} · {{ subscription.cycle }}</dd>
            <dt>Quantities</dt><dd>{{ subscription.addons.length ? subscription.addons.map((a) => `${a.label}: ${a.qty}`).join(' · ') : 'As included' }}</dd>
        </dl>
        <p v-else class="ll-td__text">No subscription yet.</p>
    </section>

    <section class="ll-card ll-td__card">
        <header class="ll-td__hd">
            <div>
                <h2 class="ll-td__h">Licence <span class="ll-chip" :data-tone="licence.tone">{{ licence.label }}</span></h2>
                <p class="ll-td__sub">Paying on time: grace, then suspension for non-payment, lifted when paid.</p>
            </div>
        </header>
        <dl class="ll-td__dl">
            <dt>Grace ends</dt><dd>{{ licence.state === 'active' ? '—' : date(props.licence.grace_ends_at) }}</dd>
            <dt>Suspended for non-payment</dt><dd>{{ props.licence.automatic_suspension ? 'Yes (lifted automatically when paid)' : 'No' }}</dd>
        </dl>
        <form v-if="canUpdate" class="ll-td__inline" @submit.prevent="saveReportEmail">
            <ApexInput v-model="reportEmail" type="email" label="Billing alerts go to" placeholder="The central default" help="Where this tenant's payment alerts are sent on our side. Blank: the central address." />
            <ApexButton type="submit" label="Save" size="sm" variant="outlined" />
        </form>
    </section>

    <section class="ll-card ll-td__card">
        <header class="ll-td__hd">
            <div>
                <h2 class="ll-td__h">Access <span class="ll-chip" :data-tone="suspension.suspended ? 'danger' : 'success'">{{ suspension.suspended ? 'Suspended' : 'Active' }}</span></h2>
                <p v-if="suspension.suspended" class="ll-td__sub">
                    <b>{{ suspension.category }}</b>: {{ suspension.reason }} · by {{ suspension.by || '—' }} on {{ suspension.at }}
                </p>
                <p v-else class="ll-td__sub">The tenant has normal access to its workspace.</p>
            </div>
            <div v-if="canSuspend" class="ll-td__act">
                <ApexButton v-if="suspension.suspended" label="Reactivate" icon="check_circle" size="sm" variant="outlined" @click="reactivate" />
                <ApexButton v-else label="Suspend" icon="block" size="sm" variant="outlined" severity="danger" @click="suspending = true" />
            </div>
        </header>
    </section>

    <section v-if="canDelete" class="ll-card ll-td__card ll-td__danger">
        <header class="ll-td__hd">
            <div>
                <h2 class="ll-td__h">Danger zone</h2>
                <p class="ll-td__sub">Permanently delete this tenant: drops its database and database user and cancels billing. This cannot be undone.</p>
            </div>
            <div class="ll-td__act">
                <ApexButton label="Delete tenant" icon="delete" severity="danger" size="sm" @click="deleting = true" />
            </div>
        </header>
    </section>

    <SubscribeTenantDialog
        v-model:open="subscribing"
        :tenant="tenant"
        :plans="plans"
        :coupons="coupons"
        :countries="countries"
        :subscription="subscription"
        :rules="rules.subscribe ?? {}"
    />
    <SuspendTenantDialog v-model:open="suspending" :tenant="tenant" :categories="suspendCategories" :rules="rules.suspend ?? {}" />
    <DeleteTenantDialog v-model:open="deleting" :tenant="tenant" />
</template>

<style scoped>
/* The tenant page's look follows the console's record pages (APEX Pando): roomy cards, a header with
   the title (and its status), a one-line description and the actions on the right; label/value rows
   with a rule between them; the counts as large figures. Tokens only, so a host's theme carries. */
.ll-td__head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; margin-block-end: 1.5rem; }
.ll-td__title { margin: 0; font-size: var(--t-2xl); font-weight: 650; color: var(--fg-default); }
.ll-td__head p { margin: 0.25rem 0 0; }
.ll-td__chips { display: flex; gap: 0.4rem; flex-wrap: wrap; }
.ll-td__stats { display: grid; grid-template-columns: repeat(auto-fill, minmax(18rem, 1fr)); gap: 1.25rem; margin-block-end: 1.25rem; }
.ll-td__stat { display: flex; flex-direction: column; gap: 0.5rem; padding: 1.5rem; border-radius: var(--r-xl); }
.ll-td__stat-label { font-size: var(--t-sm); font-weight: 600; color: var(--fg-default); }
.ll-td__stat b { font-size: 2.25rem; line-height: 1; font-weight: 750; color: var(--fg-default); }
.ll-td__grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(24rem, 1fr)); gap: 1.25rem; margin-block-end: 1.25rem; }
.ll-td__grid > .ll-td__card { margin-block-end: 0; }
.ll-td__card { padding: 1.5rem; border-radius: var(--r-xl); margin-block-end: 1.25rem; }
.ll-td__hd { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; margin-block-end: 1rem; }
.ll-td__hd:only-child { margin-block-end: 0; }
.ll-td__h { display: flex; align-items: center; gap: 0.6rem; margin: 0; font-size: var(--t-lg); font-weight: 700; color: var(--fg-default); }
.ll-td__sub { margin: 0.35rem 0 0; font-size: var(--t-sm); color: var(--fg-muted); }
.ll-td__act { display: flex; gap: 0.5rem; flex-shrink: 0; }
.ll-td__text { margin: 0; color: var(--fg-default); font-size: var(--t-sm); }
.ll-td__dl { display: grid; grid-template-columns: minmax(9rem, max-content) 1fr; margin: 0; }
.ll-td__dl dt, .ll-td__dl dd { padding: 0.7rem 0; border-block-end: 1px solid var(--border-subtle); font-size: var(--t-sm); }
.ll-td__dl dt { color: var(--fg-muted); padding-inline-end: 2rem; }
.ll-td__dl dd { margin: 0; color: var(--fg-default); overflow-wrap: anywhere; }
.ll-td__dl dt:last-of-type, .ll-td__dl dd:last-of-type { border-block-end: 0; }
.ll-td__inline { display: flex; gap: 0.5rem; align-items: flex-start; margin-block-start: 1rem; }
.ll-td__inline > :first-child { flex: 1; }
.ll-td__otp { margin-block-end: 1.25rem; }
.ll-td__otp-body { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
.ll-td__otp-code { font-size: var(--t-md); margin-inline-start: 0.35rem; user-select: all; }
.ll-td__danger { border-color: color-mix(in oklch, var(--accent-danger) 45%, var(--border-subtle)); }
</style>
