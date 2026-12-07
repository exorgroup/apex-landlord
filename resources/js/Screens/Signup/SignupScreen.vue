<script setup>
/**
 * Self-serve signup, in four steps: Account · Plan · Configure · Review. Submitting parks a pending
 * signup and emails a verification link (nothing is created or charged before the email is
 * proven); after verifying, a free plan opens the workspace and a paid one goes to Stripe Checkout.
 *
 *   - Prices are worked out from the plan's graduated tiers exactly as Stripe bills them
 *     (`graduatedPrice`; annual = monthly × 12), so checkout never surprises the buyer.
 *   - `?plan=<slug>` and `?qty[<resource>]=<n>` (the marketing site's pricing card) preselect.
 *   - A signup link with an access code reveals that code's private plan once the email typed
 *     matches the code's email (never confirming otherwise that a hidden plan exists).
 *   - The Terms must be accepted to continue (read in a dialog, or on their public page).
 *
 * Inertia's plain form: the store route is throttled, not precognitive. The server's own checks
 * (taken subdomain, promo code) come back on submit and take the visitor to the step concerned.
 */
import { computed, onMounted, ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { useMoney } from '../../composables/useMoney.js';
import { graduatedPrice } from '../../composables/pricing.js';

const props = defineProps({
    plans: { type: Array, default: () => [] },     // [{ id, slug, name, description, is_free, is_popular, price_monthly, price_annual, features[], resources[{ key, label, unit, included, cap, tiers }] }]
    centralDomain: { type: String, default: 'localhost' },
    accessCode: { type: String, default: null },
    terms: { type: Object, default: null },        // { version, effective_date, html } (also in `documents`)
    documents: { type: Object, default: () => ({}) },   // { terms, privacy, aup, dpa } → { label, version, effective_date, html } | null
    legal: { type: Object, default: () => ({}) },  // { terms, privacy, aup, dpa } → public paths
    rules: { type: Object, default: () => ({}) },
});

const page = usePage();
const { money } = useMoney();

const STEPS = ['Account', 'Plan', 'Configure', 'Review'];
const step = ref(0);
const steps = STEPS.map((label, i) => ({ value: i, label }));

const form = useForm({
    company_name: '', subdomain: '', owner_name: '', owner_email: '',
    password: '', password_confirmation: '',
    plan_id: null, cycle: 'monthly', addons: {}, coupon_code: '',
    access_code: props.accessCode,
    terms_accepted: false,
});

/* ── plans ── */
const privatePlan = ref(null);                    // revealed by the access code
const allPlans = computed(() => (privatePlan.value ? [privatePlan.value, ...props.plans] : props.plans));
const freePlan = computed(() => props.plans.find((p) => p.is_free) ?? props.plans[0]);
const plan = computed(() => allPlans.value.find((p) => p.id === form.plan_id) ?? freePlan.value);
const annual = computed(() => form.cycle === 'annual');
const per = computed(() => (annual.value ? '/yr' : '/mo'));
const choosing = ref(false);

const quantity = ref({});                         // resource key → total
function selectPlan(id) {
    form.plan_id = id;
    quantity.value = Object.fromEntries((allPlans.value.find((p) => p.id === id)?.resources ?? []).map((r) => [r.key, r.included ?? 0]));
    choosing.value = false;
}
const clamp = (r, n) => {
    let v = Math.max(r.included ?? 0, Math.floor(Number(n) || 0));   // never below what is included
    if (r.cap != null) v = Math.min(r.cap, v);

    return v;
};

/* ── money ── */
const monthlyHeadline = (p) => (p.is_free ? 0 : (annual.value ? p.price_annual / 12 : p.price_monthly));
const line = (r) => graduatedPrice(r.tiers, quantity.value[r.key] ?? 0) * (annual.value ? 12 : 1);
const base = computed(() => (plan.value?.is_free ? 0 : Number(annual.value ? plan.value.price_annual : plan.value.price_monthly)));
const total = computed(() => base.value + (plan.value?.resources ?? []).reduce((sum, r) => sum + line(r), 0));
const charges = computed(() => total.value > 0);   // any charge, even a free plan's extras → Stripe
const featureLines = computed(() => (plan.value?.features ?? []).map((f) => (f.type === 'number' ? `${f.label}: ${f.value}${f.unit ? ` ${f.unit}` : ''}` : f.label)));
const unitOf = (r) => (r.unit && r.unit.toLowerCase() !== (r.label ?? '').toLowerCase() ? ` ${r.unit}` : '');

/* ── step 1: the account ── */
let subdomainTouched = false;
const label = (s) => (s || '').toLowerCase().trim().replace(/[^a-z0-9-]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 30);
function onCompany(v) {
    form.company_name = v;
    if (!subdomainTouched) form.subdomain = label(v);
}
function onSubdomain(v) {
    subdomainTouched = true;
    form.subdomain = label(v);
}

const accountReady = computed(() => form.company_name.trim() && form.subdomain.length >= 3 && form.owner_name.trim()
    && /\S+@\S+\.\S+/.test(form.owner_email) && form.password.length >= 8
    && form.password === form.password_confirmation && form.terms_accepted);

/* ── the Terms ── */
/* Any legal document, read on the page in one dialog (the Terms with "I agree"). The public
   page stays linked inside the dialog for anyone who wants it whole. */
const LABELS = { terms: 'Terms and Conditions', privacy: 'Privacy Policy', aup: 'Acceptable Use Policy', dpa: 'Data Processing Agreement' };
const reading = ref(null);                        // the key being read
const doc = computed(() => (reading.value ? (props.documents[reading.value] ?? (reading.value === 'terms' ? props.terms : null)) : null));
const docTitle = computed(() => doc.value?.label ?? LABELS[reading.value] ?? '');
const docSubtitle = computed(() => (doc.value ? `Version ${doc.value.version}${doc.value.effective_date ? ` · effective ${doc.value.effective_date}` : ''}` : undefined));
const readingOpen = computed({ get: () => reading.value !== null, set: (v) => { if (!v) reading.value = null; } });
function agree() {
    form.terms_accepted = true;
    reading.value = null;
}

/* "Change plan" offers the OTHER plans: the chosen one is already shown above. */
const otherPlans = computed(() => allPlans.value.filter((p) => p.id !== form.plan_id));

/* ── moving between steps ── */
async function revealPrivatePlan() {
    if (!props.accessCode) return;
    try {
        const { data } = await axios.post(route('signup.code.resolve', { code: props.accessCode }), { email: form.owner_email });
        privatePlan.value = data.plan ?? null;
        if (data.plan) selectPlan(data.plan.id);
        else if (!props.plans.some((p) => p.id === form.plan_id)) selectPlan(freePlan.value.id);
    } catch {
        privatePlan.value = null;
    }
}

async function next() {
    if (step.value === 0) await revealPrivatePlan();
    step.value = Math.min(STEPS.length - 1, step.value + 1);
}
const back = () => { step.value = Math.max(0, step.value - 1); };

const ACCOUNT_FIELDS = ['company_name', 'subdomain', 'owner_name', 'owner_email', 'password', 'terms_accepted'];
function submit() {
    form.addons = { ...quantity.value };
    form.post(route('signup.store'), {
        onError: (errors) => {
            if (ACCOUNT_FIELDS.some((f) => errors[f])) step.value = 0;
            else if (errors.addons) step.value = 2;
            form.reset('password', 'password_confirmation');
        },
    });
}

const flashError = computed(() => page.props.flash?.error);

/* The pricing page's choice: ?plan=<slug>&qty[users]=8 */
onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const chosen = props.plans.find((p) => p.slug === params.get('plan')) ?? freePlan.value;
    if (!chosen) return;
    selectPlan(chosen.id);
    for (const [key, value] of params.entries()) {
        const m = /^qty\[(.+)\]$/.exec(key);
        const r = m && plan.value.resources?.find((res) => res.key === m[1]);
        if (r) quantity.value = { ...quantity.value, [r.key]: clamp(r, value) };
    }
});
</script>

<template>
    <div class="ll-wide ll-su">
        <ApexMessage v-if="flashError" severity="warn" :closable="false" class="ll-su__flash">{{ flashError }}</ApexMessage>

        <ApexSteps :steps="steps" :model-value="step" steps-only class="ll-su__steps" />

        <!-- 1 · Account -->
        <section v-if="step === 0" class="ll-su__panel">
            <h2 class="ll-su__h">Create your workspace</h2>
            <p class="ll-muted">Who is this account for? You can invite your team later.</p>
            <div class="ll-su__grid">
                <ApexInput :model-value="form.company_name" label="Company or organisation" class="ll-su__full" autocomplete="organization" :error="form.errors.company_name" @update:model-value="onCompany" />
                <ApexInput :model-value="form.subdomain" label="Workspace address" :suffix="`.${centralDomain}`" class="ll-su__full" mono
                           help="Lowercase letters, digits and dashes. It cannot be changed later." :error="form.errors.subdomain" @update:model-value="onSubdomain" />
                <ApexInput v-model="form.owner_name" label="Your name" autocomplete="name" :error="form.errors.owner_name" />
                <ApexInput v-model="form.owner_email" type="email" label="Work email" autocomplete="email" :error="form.errors.owner_email" />
                <ApexPassword v-model="form.password" label="Password" autocomplete="new-password" :error="form.errors.password" />
                <ApexPassword v-model="form.password_confirmation" label="Repeat the password" autocomplete="new-password" :meter="false" :checklist="false"
                              :error="form.password_confirmation && form.password !== form.password_confirmation ? 'The passwords do not match.' : undefined" />
            </div>

            <div class="ll-su__terms">
                <ApexCheckbox v-model="form.terms_accepted" :error="form.errors.terms_accepted">
                    I have read and agree to the
                    <button type="button" class="ll-su__link" @click.prevent="reading = 'terms'">Terms and Conditions</button>.
                </ApexCheckbox>
                <p class="ll-small ll-su__legal">
                    <button type="button" class="ll-su__link ll-su__link--quiet" @click="reading = 'privacy'">Privacy Policy</button>
                    <button type="button" class="ll-su__link ll-su__link--quiet" @click="reading = 'aup'">Acceptable Use</button>
                    <button type="button" class="ll-su__link ll-su__link--quiet" @click="reading = 'dpa'">Data Processing Agreement</button>
                </p>
            </div>
        </section>

        <!-- 2 · Plan -->
        <section v-else-if="step === 1" class="ll-su__panel">
            <div class="ll-su__head">
                <div>
                    <h2 class="ll-su__h">Your plan</h2>
                    <p class="ll-muted">Choose how you are billed, or another plan.</p>
                </div>
                <ApexSegmented v-model="form.cycle" :options="[{ value: 'monthly', label: 'Monthly' }, { value: 'annual', label: 'Annually' }]" aria-label="Billing" />
            </div>

            <div class="ll-card ll-su__plan">
                <div class="ll-su__plan-name">
                    <b>{{ plan?.name }}</b>
                    <span v-if="plan?.is_popular" class="ll-chip" data-tone="info">Popular</span>
                </div>
                <p v-if="plan?.description" class="ll-muted">{{ plan.description }}</p>
                <p class="ll-su__price">
                    <b>{{ money(monthlyHeadline(plan)) }}</b><span v-if="!plan?.is_free" class="ll-muted"> /month</span>
                </p>
                <p class="ll-muted ll-small">
                    {{ plan?.is_free ? 'No card needed.' : (annual ? `${money(plan.price_annual)} billed yearly` : `or ${money(plan.price_annual)} a year`) }}
                </p>
                <p v-if="plan?.resources?.length" class="ll-su__included">
                    <span v-for="r in plan.resources" :key="r.key"><b>{{ r.included ?? 0 }}</b>{{ unitOf(r) }} {{ r.label.toLowerCase() }} included</span>
                </p>
                <ul v-if="featureLines.length" class="ll-su__features">
                    <li v-for="f in featureLines" :key="f"><ApexIcon name="check" :size="16" /> {{ f }}</li>
                </ul>
            </div>

            <ApexButton v-if="otherPlans.length" :label="choosing ? 'Hide the other plans' : 'Change plan'" variant="text" size="sm" @click="choosing = !choosing" />
            <div v-if="choosing" class="ll-su__choices">
                <button v-for="p in otherPlans" :key="p.id" type="button" class="ll-su__choice" @click="selectPlan(p.id)">
                    <b>{{ p.name }}</b>
                    <span>{{ money(monthlyHeadline(p)) }}<span v-if="!p.is_free" class="ll-muted"> /month</span></span>
                </button>
            </div>
        </section>

        <!-- 3 · Configure -->
        <section v-else-if="step === 2" class="ll-su__panel">
            <h2 class="ll-su__h">How much do you need?</h2>
            <p class="ll-muted">What the plan includes is free; anything above is priced from the plan's rates.</p>
            <p v-if="!plan?.resources?.length" class="ll-muted">Nothing to configure on this plan.</p>
            <div v-else class="ll-su__grid">
                <div v-for="r in plan.resources" :key="r.key" class="ll-su__qty">
                    <ApexStepper
                        :model-value="quantity[r.key] ?? 0"
                        :label="r.label"
                        :min="r.included ?? 0"
                        :max="r.cap ?? undefined"
                        :help="`${r.included ?? 0}${unitOf(r)} included${r.cap != null ? `, at most ${r.cap}` : ''}`"
                        @update:model-value="(v) => { quantity = { ...quantity, [r.key]: clamp(r, v) }; }"
                    />
                    <span class="ll-small" :class="{ 'll-muted': !line(r) }">{{ line(r) ? `${money(line(r))}${per}` : 'Included' }}</span>
                </div>
            </div>
            <p v-if="form.errors.addons" class="ll-su__error">{{ form.errors.addons }}</p>
        </section>

        <!-- 4 · Review -->
        <section v-else class="ll-su__panel">
            <h2 class="ll-su__h">{{ charges ? 'Review, then pay' : 'Confirm your free plan' }}</h2>
            <p class="ll-muted">{{ charges ? 'Confirm your email next, then pay securely with Stripe.' : 'No card needed: confirm your email and your workspace is ready.' }}</p>

            <div class="ll-card ll-su__summary">
                <div class="ll-su__row"><span>{{ plan?.name }} plan · {{ annual ? 'annual' : 'monthly' }}</span><span>{{ base ? `${money(base)}${per}` : money(0) }}</span></div>
                <div v-for="r in plan?.resources ?? []" :key="r.key" class="ll-su__row">
                    <span>{{ quantity[r.key] ?? 0 }}{{ unitOf(r) }} {{ r.label.toLowerCase() }} <span class="ll-muted">· {{ r.included ?? 0 }} included</span></span>
                    <span>{{ line(r) ? `${money(line(r))}${per}` : '—' }}</span>
                </div>
                <div class="ll-su__row"><span>Workspace</span><code class="ll-code">{{ form.subdomain || 'workspace' }}.{{ centralDomain }}</code></div>

                <ApexInput v-if="charges" v-model="form.coupon_code" label="Promo code" transform="upper" mono class="ll-su__promo" :maxlength="64"
                           help="Optional. Applied at checkout." :error="form.errors.coupon_code" />

                <div class="ll-su__total">
                    <span>{{ charges ? (annual ? 'Total per year' : 'Total per month') : 'Due today' }}</span>
                    <b>{{ money(total) }}</b>
                </div>
                <p v-if="charges" class="ll-muted ll-small ll-su__vat">Before VAT, which is added at checkout.</p>
            </div>
        </section>

        <footer class="ll-su__foot">
            <ApexButton label="Back" icon="chevron_left" variant="text" :disabled="step === 0" @click="back" />
            <span class="ll-muted ll-small">Step {{ step + 1 }} of {{ STEPS.length }}</span>
            <ApexButton v-if="step < STEPS.length - 1" label="Continue" icon="chevron_right" icon-pos="right" :disabled="step === 0 && !accountReady" @click="next" />
            <ApexButton v-else :label="charges ? 'Confirm and continue' : 'Create workspace'" icon="chevron_right" icon-pos="right"
                        :loading="form.processing" :disabled="!form.terms_accepted" @click="submit" />
        </footer>

        <ApexDialog v-model:visible="readingOpen" eyebrow="Legal" icon="gavel" :header="docTitle" :subtitle="docSubtitle" width="46rem" modal>
            <!-- The operator's own published document (Legal documents), rendered as written. -->
            <div v-if="doc" class="ll-su__terms-body" v-html="doc.html" />
            <p v-else class="ll-muted">This document is being prepared. Please try again shortly.</p>
            <div class="ll-su__terms-actions">
                <a v-if="doc && legal[reading]" :href="legal[reading]" target="_blank" rel="noopener" class="ll-small">Open the full page</a>
                <span class="ll-su__spacer" />
                <ApexButton label="Close" variant="text" severity="secondary" @click="reading = null" />
                <ApexButton v-if="reading === 'terms' && doc" label="I agree" @click="agree" />
            </div>
        </ApexDialog>
    </div>
</template>

<style scoped>
.ll-su { display: grid; gap: 1.25rem; }
.ll-su__flash { margin: 0; }
.ll-su__panel { display: grid; gap: 0.75rem; }
.ll-su__h { margin: 0; font-size: var(--t-xl); font-weight: 650; color: var(--fg-default); }
.ll-su__panel > .ll-muted { margin: 0; }
.ll-su__grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; margin-block-start: 0.5rem; }
@media (max-width: 40rem) { .ll-su__grid { grid-template-columns: 1fr; } }
.ll-su__full { grid-column: 1 / -1; }
.ll-su__terms { display: grid; gap: 0.35rem; margin-block-start: 0.5rem; }
.ll-su__link { background: none; border: 0; padding: 0; font: inherit; color: var(--accent-primary); text-decoration: underline; cursor: pointer; }
.ll-su__legal { display: flex; flex-wrap: wrap; gap: 0.35rem 1rem; margin: 0; padding-inline-start: 1.75rem; }
.ll-su__link--quiet { color: var(--fg-muted); font-size: inherit; }
.ll-su__link--quiet:hover { color: var(--accent-primary); }
.ll-su__head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap; }
.ll-su__head .ll-muted { margin: 0.25rem 0 0; }
.ll-su__plan { display: grid; gap: 0.35rem; border-color: var(--accent-primary); }
.ll-su__plan p { margin: 0; }
.ll-su__plan-name { display: flex; align-items: center; gap: 0.5rem; font-size: var(--t-lg); color: var(--fg-default); }
.ll-su__price b { font-size: var(--t-2xl); color: var(--fg-default); }
.ll-su__included { display: flex; flex-wrap: wrap; gap: 0.25rem 1.25rem; font-size: var(--t-sm); margin-block-start: 0.5rem !important; }
.ll-su__features { list-style: none; margin: 0.5rem 0 0; padding: 0; display: grid; gap: 0.3rem; font-size: var(--t-sm); }
.ll-su__features li { display: flex; align-items: center; gap: 0.4rem; color: var(--fg-default); }
.ll-su__features :deep(.apex-icon) { color: var(--accent-success); }
.ll-su__choices { display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: 0.75rem; }
.ll-su__choice { display: grid; gap: 0.25rem; text-align: start; padding: 0.85rem 1rem; border: 1px solid var(--border-subtle); border-radius: var(--r-lg); background: var(--bg-surface); color: var(--fg-default); font: inherit; cursor: pointer; }
.ll-su__choice:hover { border-color: var(--border-default); }
.ll-su__qty { display: grid; gap: 0.35rem; }
.ll-su__error { color: var(--accent-danger); font-size: var(--t-sm); margin: 0; }
.ll-su__summary { display: grid; gap: 0.6rem; }
.ll-su__row { display: flex; justify-content: space-between; gap: 1rem; font-size: var(--t-sm); color: var(--fg-default); }
.ll-su__promo { margin-block-start: 0.5rem; }
.ll-su__total { display: flex; justify-content: space-between; align-items: baseline; padding-block-start: 0.75rem; border-block-start: 1px solid var(--border-subtle); }
.ll-su__total b { font-size: var(--t-xl); color: var(--fg-default); }
.ll-su__vat { margin: 0; text-align: end; }
.ll-su__foot { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding-block-start: 1rem; border-block-start: 1px solid var(--border-subtle); }
.ll-su__terms-body { max-height: 56vh; overflow-y: auto; line-height: 1.6; color: var(--fg-default); }
.ll-su__terms-actions { display: flex; align-items: center; gap: 0.5rem; margin-block-start: 1rem; }
.ll-su__spacer { flex: 1; }
</style>
