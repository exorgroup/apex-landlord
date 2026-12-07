<script setup>
/**
 * Plans & Packages — what customers can subscribe to. Built to the Features reference (D21); what
 * is particular to plans:
 *
 *   - One ApexForm modal, sidebar layout: Details · Pricing · Features · Resources. Features and
 *     Resources come from the catalogue (Features, Resources screens), so a new catalogue entry
 *     appears here with no code change.
 *   - Resources are priced in graduated tiers (TierEditor, through ApexForm's field slot).
 *   - The slug follows the name until the operator types one; Free locks both prices at 0.
 *   - Saving an edit first lists what changed. If tenants are on the plan the server then offers
 *     to migrate them (notify + new terms at their next billing); "Not now" grandfathers them.
 *   - Every create/edit is pushed to Stripe; "Sync to Stripe" (on the page) re-pushes them all.
 *   - Custom plans have private access codes (AccessCodesDialog).
 */
import { computed, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useForm } from '@inertiajs/vue3';   // Precognition is built into Inertia's useForm (2.3+)
import { useApexAlert } from '@exorgroup/apex-ui';
import { useCan } from '@apex/autentica';
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';
import { useServerTable } from '../../composables/useServerTable.js';
import { useRecordDialog } from '../../composables/useRecordDialog.js';
import { usePostAction } from '../../composables/usePostAction.js';
import { useMoney } from '../../composables/useMoney.js';
import TierEditor from '../../Components/TierEditor.vue';
import AccessCodesDialog from './AccessCodesDialog.vue';

const props = defineProps({
    plans: { type: Object, required: true },             // Laravel paginator
    filters: { type: Object, default: () => ({}) },
    featureDefs: { type: Array, default: () => [] },      // [{ key, label, type, unit, section }]
    resourceDefs: { type: Array, default: () => [] },     // [{ key, label, unit, section }]
    rules: { type: Object, default: () => ({}) },
});

const RESOURCE = 'landlord_plans';
const { can } = useCan();
const canUpdate = computed(() => can(RESOURCE, 'update'));
const canDelete = computed(() => can(RESOURCE, 'delete'));

const page = usePage();
const { saveRecord, deleteRecord } = useRecordActions();
const { confirm, notify } = useApexAlert();
const post = usePostAction();
const { currency, money } = useMoney();

/* ── the table (server-driven) ── */
const columns = [
    { field: 'name', header: 'Plan', sortable: true, minWidth: '14rem' },
    { field: 'base_price_monthly', header: 'Price', sortable: true, minWidth: '10rem' },
    { field: 'includes', header: 'Includes', minWidth: '14rem' },
    { field: 'tenants', header: 'Tenants', minWidth: '5rem', align: 'right' },
    { field: 'is_published', header: 'Status', minWidth: '7rem' },
    { field: 'actions', header: '', minWidth: '9rem', frozen: true, alignFrozen: 'right', fixed: true },
];

const { search, rows, first, sortField, sortOrder, onPage, onSort } = useServerTable('landlord.plans.index', () => props.plans, props.filters, 'sort_order');

const resourceLabel = Object.fromEntries(props.resourceDefs.map((r) => [r.key, r]));

/* "5 screens included · more available": the free first tier, and whether more can be bought. */
function includes(row) {
    return Object.entries(row.resources ?? {}).map(([key, { tiers }]) => {
        const def = resourceLabel[key];
        const name = def?.unit || (def?.label ?? key).toLowerCase();   // a unit keeps its case (GB)
        const free = Number(tiers[0]?.unit_price) === 0 ? (tiers[0].up_to ?? '∞') : 0;
        const top = tiers[tiers.length - 1];
        const more = tiers.length > (free ? 1 : 0) ? (top.up_to == null ? ' + more' : ` (max ${top.up_to})`) : '';

        return `${free} ${name}${more}`;
    }).join(' · ');
}

function priceText(row) {
    if (row.is_free) return 'Free';
    if (Number(row.base_price_monthly) === 0 && Number(row.base_price_annual) === 0) return row.is_custom ? 'Contact sales' : '—';

    return `${money(row.base_price_monthly)}/mo · ${money(row.base_price_annual)}/yr`;
}

/* ── the dialog ── */
const blankFeatures = () => Object.fromEntries(props.featureDefs.map((f) => [f.key, f.type === 'number' ? null : false]));
const blankResources = () => Object.fromEntries(props.resourceDefs.map((r) => [r.key, { tiers: [] }]));
const BLANK = {
    name: '', slug: '', description: '',
    is_free: false, is_published: false, is_popular: false, is_custom: false,
    base_price_monthly: 0, base_price_annual: 0, sort_order: 0,
    features: blankFeatures(), resources: blankResources(),
};

const { editing, viewing, openCreate: openBlank, openRow, requestClose, dialogOpen, field, close } = useRecordDialog({
    form: () => form,
    blank: BLANK,
    canUpdate,
    noun: 'plan',
    toForm: (row) => ({
        ...row,
        base_price_monthly: Number(row.base_price_monthly ?? 0),
        base_price_annual: Number(row.base_price_annual ?? 0),
        features: { ...blankFeatures(), ...(row.features ?? {}) },
        resources: {
            ...blankResources(),
            ...Object.fromEntries(Object.entries(row.resources ?? {}).map(([k, v]) => [k, {
                tiers: (v.tiers ?? []).map((t) => ({ up_to: t.up_to ?? null, unit_price: Number(t.unit_price ?? 0) })),
            }])),
        },
    }),
});

const form = useForm(
    () => (editing.value ? 'put' : 'post'),
    () => (editing.value ? route('landlord.plans.update', editing.value.id) : route('landlord.plans.store')),
    JSON.parse(JSON.stringify(BLANK)),
);

/* The slug follows the name on a new plan, until the operator types their own. */
const slugify = (s) => (s || '').toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
let slugTouched = false;
function openCreate() {
    slugTouched = false;
    openBlank();
}
watch(() => form.name, (name) => { if (!editing.value && !slugTouched) form.slug = slugify(name); });
watch(() => form.slug, (slug) => { if (!editing.value && slug !== slugify(form.name)) slugTouched = true; });
watch(() => form.is_free, (free) => { if (free) { form.base_price_monthly = 0; form.base_price_annual = 0; } });

const featureField = (f) => ({
    key: `features.${f.key}`,
    label: f.unit ? `${f.label} (${f.unit})` : f.label,
    ...(f.type === 'number'
        ? { type: 'number', min: 0, help: 'Blank: not included.' }
        : { type: 'switch' }),
});

const schema = computed(() => ({
    eyebrow: 'Plan',
    icon: 'workspace_premium',
    title: viewing.value ? 'Plan' : (editing.value ? 'Edit Plan' : 'New Plan'),
    subtitle: 'Pricing, features and capacity of a subscription plan.',
    submitLabel: editing.value ? 'Save changes' : 'Create',
    layout: 'sidebar',
    shell: 'modal',
    sections: [
        {
            id: 'details',
            title: 'Details',
            icon: 'info',
            columns: 2,
            fields: [
                { key: 'name', label: 'Name', type: 'text', rules: props.rules.name },
                { key: 'slug', label: 'Slug', type: 'text', rules: props.rules.slug, help: 'Lowercase, used in links.' },
                { key: 'description', label: 'Description', type: 'textarea', rules: props.rules.description, rows: 2, span: 2 },
                { key: 'is_published', label: 'Published', type: 'switch', help: 'Shown on the pricing page and at signup.' },
                { key: 'is_popular', label: 'Popular', type: 'switch', help: 'Highlighted on the pricing page.' },
                { key: 'is_custom', label: 'Custom', type: 'switch', help: 'A negotiated plan: reached by access code; with no price it shows “Contact sales”.' },
                { key: 'sort_order', label: 'Order', type: 'number', rules: props.rules.sort_order, min: 0 },
            ].map(field),
        },
        {
            id: 'pricing',
            title: 'Pricing',
            icon: 'payments',
            columns: 2,
            fields: [
                { key: 'is_free', label: 'Free plan', type: 'switch', span: 2, help: 'No subscription charge; add-ons can still be bought.' },
                { key: 'base_price_monthly', label: 'Monthly price', type: 'money', currency: currency.value.code, rules: props.rules.base_price_monthly, min: 0, disabledIf: { field: 'is_free', truthy: true } },
                { key: 'base_price_annual', label: 'Annual price', type: 'money', currency: currency.value.code, rules: props.rules.base_price_annual, min: 0, disabledIf: { field: 'is_free', truthy: true } },
            ].map(field),
        },
        {
            id: 'features',
            title: 'Features',
            icon: 'tune',
            columns: 2,
            fields: props.featureDefs.length
                ? props.featureDefs.map(featureField).map(field)
                : [],
            subtitle: props.featureDefs.length ? undefined : 'No features in the catalogue yet.',
        },
        {
            id: 'resources',
            title: 'Resources',
            icon: 'database',
            subtitle: 'Graduated pricing per resource: each bracket at its own price. A first bracket at 0 is included free.',
            columns: 1,
            fields: props.resourceDefs.map((r) => ({ key: `resources.${r.key}.tiers`, label: r.label, type: 'text' })),
        },
    ],
}));

/* Server errors for one resource's tiers, by "row.field". */
const tierErrors = (key) => Object.fromEntries(Object.entries(form.errors)
    .filter(([path]) => path.startsWith(`resources.${key}.tiers.`))
    .map(([path, msg]) => [path.slice(`resources.${key}.tiers.`.length), msg]));

/* ── saving: what changed, then the subscribers ── */
const fmt = (v) => (typeof v === 'boolean' ? (v ? 'Yes' : 'No') : (v === '' || v == null ? '—' : String(v)));
const fmtTiers = (tiers) => (tiers ?? []).map((t) => `${money(t.unit_price)}${t.up_to ? ` to ${t.up_to}` : '+'}`).join(' / ') || 'Not offered';
const SCALARS = [['name', 'Name'], ['slug', 'Slug'], ['description', 'Description'], ['is_free', 'Free'], ['is_published', 'Published'], ['is_popular', 'Popular'], ['is_custom', 'Custom'], ['base_price_monthly', 'Monthly price'], ['base_price_annual', 'Annual price'], ['sort_order', 'Order']];

function changes() {
    const was = editingValues.value;
    const out = [];
    for (const [k, label] of SCALARS) if (JSON.stringify(form[k]) !== JSON.stringify(was[k])) out.push({ label, from: fmt(was[k]), to: fmt(form[k]) });
    for (const f of props.featureDefs) {
        const a = was.features?.[f.key];
        const b = form.features?.[f.key];
        if (JSON.stringify(a) !== JSON.stringify(b)) out.push({ label: f.label, from: fmt(a), to: fmt(b) });
    }
    for (const r of props.resourceDefs) {
        const a = was.resources?.[r.key]?.tiers;
        const b = form.resources?.[r.key]?.tiers;
        if (JSON.stringify(a ?? []) !== JSON.stringify(b ?? [])) out.push({ label: `${r.label} pricing`, from: fmtTiers(a), to: fmtTiers(b) });
    }

    return out;
}

/* The values the dialog opened with (the change list compares against them). */
const editingValues = ref({});
watch(dialogOpen, (open) => { if (open) editingValues.value = JSON.parse(JSON.stringify(form.data())); });

async function save() {
    const editingRow = editing.value;

    if (editingRow) {
        const list = changes();
        if (!list.length) {
            notify({ tone: 'info', title: 'No changes', message: 'There is nothing to save.', autoClose: 2500 });
            return;
        }
        await saveRecord(form, route('landlord.plans.update', editingRow.id), {
            method: 'put',
            confirm: { tone: 'warn', title: `Save changes to ${editingRow.name}?`, message: 'It is also updated in Stripe.', changes: list, confirmText: 'Save', cancelText: 'Keep editing' },
            savingTitle: 'Saving and syncing to Stripe…',
            savedTitle: 'Plan saved',
            onSuccess: close,
        });
        offerMigration();
    } else {
        await saveRecord(form, route('landlord.plans.store'), {
            method: 'post',
            savingTitle: 'Creating and syncing to Stripe…',
            savedTitle: 'Plan created',
            onSuccess: close,
        });
    }
}

/* After an edit that changes what subscribers get or pay, the server offers to migrate them. */
async function offerMigration() {
    const offer = page.props.landlordMigration;
    if (!offer) return;

    /* The server words each change as a sentence (the same lines go into the subscribers' email).
       "Label: a → b" becomes a from/to row; the rest ("Added: …", "Storage added") is said in words. */
    const rows = [];
    const said = [];
    for (const line of offer.changes ?? []) {
        const m = /^(.+?): (.+) → (.+)$/.exec(line);
        if (m) rows.push({ label: m[1], from: m[2], to: m[3] });
        else said.push(line);
    }

    const ok = await confirm({
        tone: 'info',
        title: `Apply the changes to ${offer.affected} tenant${offer.affected === 1 ? '' : 's'} on ${offer.plan}?`,
        message: [...said.map((s) => `${s}.`), 'They are emailed, and subscribed tenants move to the new terms at their next billing period (no charge now). “Not now” keeps their current terms.'].join(' '),
        changes: rows,
        confirmText: 'Notify & migrate',
        cancelText: 'Not now',
    });
    if (ok) post(route('landlord.plans.migrate', offer.plan_id), { workingTitle: 'Migrating…', doneTitle: 'Subscribers migrated', refusedTitle: 'Not migrated' });
}

function remove(row) {
    deleteRecord(route('landlord.plans.destroy', row.id), {
        confirm: {
            tone: 'danger',
            title: `Archive “${row.name}”?`,
            message: row.tenants
                ? `${row.tenants} tenant${row.tenants === 1 ? ' is' : 's are'} on it and stay on it; it can no longer be chosen.`
                : 'It can no longer be chosen. The slug becomes free for a new plan.',
            confirmText: 'Archive',
            cancelText: 'Cancel',
        },
        deletingTitle: 'Archiving…',
        deletedTitle: 'Plan archived',
        refusedTitle: 'Not archived',
    });
}

function syncStripe() {
    post(route('landlord.plans.sync-stripe'), {
        confirm: { tone: 'info', title: 'Push every plan to Stripe?', message: 'Products and prices are created or updated to match the catalogue.', confirmText: 'Sync', cancelText: 'Cancel' },
        workingTitle: 'Syncing to Stripe…',
        doneTitle: 'Synced to Stripe',
        refusedTitle: 'Not synced',
    });
}

/* ── access codes ── */
const codesFor = ref(null);
const codesOpen = computed({ get: () => codesFor.value !== null, set: (v) => { if (!v) codesFor.value = null; } });

defineExpose({ openCreate, syncStripe });
</script>

<template>
    <div class="ll-card">
        <div class="ll-bar">
            <ApexInput v-model="search" class="ll-search" placeholder="Search name or slug" leading-icon="search" clearable aria-label="Search plans" />
        </div>

        <ApexDataTable
            :value="plans.data"
            :columns="columns"
            data-key="id"
            lazy
            paginator
            :rows="rows"
            :first="first"
            :total-records="plans.total"
            :rows-per-page-options="[10, 25, 50]"
            :sort-field="sortField"
            :sort-order="sortOrder"
            grid-lines="horizontal"
            hoverable
            paginator-template="Showing {first} to {last} of {total} plans"
            empty-message="No plans yet."
            @page="onPage"
            @sort="onSort"
            @row-click="(e) => openRow(e.data)"
        >
            <template #cell:name="{ row }">
                <span class="ll-who">
                    <b>{{ row.name }}
                        <span v-if="row.is_popular" class="ll-chip" data-tone="info">Popular</span>
                        <span v-if="row.is_custom" class="ll-chip">Custom</span>
                    </b>
                    <code class="ll-key">{{ row.slug }}</code>
                </span>
            </template>

            <template #cell:base_price_monthly="{ row }">
                <span :class="{ 'll-muted': row.is_free || priceText(row) === 'Contact sales' }">{{ priceText(row) }}</span>
            </template>

            <template #cell:includes="{ row }">
                <span :class="{ 'll-muted': !includes(row) }">{{ includes(row) || '—' }}</span>
            </template>

            <template #cell:is_published="{ row }">
                <span class="ll-chip" :data-tone="row.is_published ? 'success' : 'muted'">{{ row.is_published ? 'Published' : 'Draft' }}</span>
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
                    <ApexButton
                        v-if="row.is_custom && canUpdate"
                        v-apex-tooltip.top="'Access codes'"
                        icon="key"
                        icon-only
                        label="Access codes"
                        variant="text"
                        size="sm"
                        rounded
                        severity="secondary"
                        @click="codesFor = row"
                    />
                    <ApexButton v-if="canDelete" v-apex-tooltip.top="'Archive'" icon="delete" icon-only label="Archive" variant="text" size="sm" rounded severity="danger" @click="remove(row)" />
                </span>
            </template>
        </ApexDataTable>
    </div>

    <ApexForm v-model:open="dialogOpen" :schema="schema" :form="form" shell="modal" :actions="!viewing" @submit="save" @cancel="requestClose">
        <template v-for="r in resourceDefs" :key="r.key" #[`field-resources.${r.key}.tiers`]="{ value, update, blur }">
            <TierEditor
                :model-value="value"
                :label="r.label"
                :unit="r.unit"
                :currency="currency.code"
                :symbol="currency.symbol"
                :errors="tierErrors(r.key)"
                :readonly="viewing"
                @update:model-value="update"
                @blur="blur"
            />
        </template>
    </ApexForm>

    <AccessCodesDialog v-model:visible="codesOpen" :plan="codesFor" />
</template>
