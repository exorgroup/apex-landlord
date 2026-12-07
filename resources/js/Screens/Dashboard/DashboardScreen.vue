<script setup>
/**
 * The console's overview: headline numbers with their trend over the chosen period (7 / 30 /
 * 90 days, in the URL), revenue over time, which plans tenants are on, the newest tenants, what
 * the plans' features reach and, when the app sells storage, how much of the pool is sold.
 *
 * All colours come from the theme's tokens (D17 layer 1), so a host's palette carries through;
 * plans take the accent colours in order. Icons are ApexIcon names from the server (a host's
 * extra stat cards bring their own, `landlord.dashboard.stats`).
 */
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { useMoney } from '../../composables/useMoney.js';

const props = defineProps({
    dashboard: { type: Object, required: true },   // DashboardService::build()
});

const { money } = useMoney();
const d = computed(() => props.dashboard);

const PERIODS = [{ value: '7d', label: '7 days' }, { value: '30d', label: '30 days' }, { value: '90d', label: '90 days' }];
const periodLabel = computed(() => PERIODS.find((p) => p.value === d.value.period)?.label ?? '');
const setPeriod = (period) => router.get(route('landlord.dashboard'), { period }, { preserveScroll: true, preserveState: true, replace: true });

/* Plans take the theme's accents in order (`--ll-plan-1…8`, set below). A pie colours its slices
   from the chart's palette by position, so the same eight are handed to the chart as its palette:
   the legend and the slices cannot disagree. */
const colourOf = (i) => `var(--ll-plan-${(i % 8) + 1})`;   // 8: the chart palette's size

const hiddenAxis = { grid: false, line: false, ticks: false };
const spark = (stat) => [{
    id: stat.key, name: stat.label, type: 'line',
    data: (stat.spark ?? []).map((y, i) => ({ i, y })), xKey: 'i', yKey: 'y',
    color: 'currentColor', fillOpacity: 0.15,
}];

/* ── revenue over the period ── */
const trendRows = computed(() => (d.value.trend?.labels ?? []).map((label, i) => ({
    label: label.slice(5),                                       // MM-DD
    mrr: Number(d.value.trend.revenue?.[i] ?? 0),
    paid: Number(d.value.trend.paid?.[i] ?? 0),
})));
const trendSeries = computed(() => [
    { id: 'mrr', name: 'Monthly revenue', type: 'line', data: trendRows.value, xKey: 'label', yKey: 'mrr', color: 'var(--accent-primary)', fillOpacity: 0.12 },
]);

/* ── plan mix ── */
const segments = computed(() => (d.value.mix?.segments ?? []).map((s, i) => ({ ...s, color: colourOf(i) })));
const mixSeries = computed(() => [{
    id: 'mix', name: 'Tenants', type: 'pie',
    /* Every plan, even at 0, so slice N keeps plan N's colour. */
    data: segments.value.map((s) => ({ x: s.name, y: s.count })),
}]);

/* ── features: the share of tenants each reaches ── */
const tenantTotal = computed(() => Math.max(1, d.value.mix?.total ?? 0));
const reach = (f) => Math.round((f.val / tenantTotal.value) * 100);

const openTenant = (t) => router.visit(route('landlord.tenants.show', t.id));
</script>

<template>
    <div class="ll-db">
    <div class="ll-db__period">
        <ApexSegmented :model-value="d.period" :options="PERIODS" aria-label="Period" @update:model-value="setPeriod" />
    </div>

    <!-- The headline numbers -->
    <div class="ll-db__kpis">
        <section v-for="s in d.stats" :key="s.key" class="ll-card ll-db__kpi">
            <div class="ll-db__kpi-top">
                <span class="ll-db__kpi-icon"><ApexIcon :name="s.icon" :size="18" /></span>
                <span class="ll-muted ll-small">{{ s.label }}</span>
            </div>
            <b class="ll-db__kpi-value">{{ s.value }}</b>
            <div class="ll-db__kpi-foot">
                <span class="ll-chip" :data-tone="s.dir === 'up' ? 'success' : 'danger'">{{ s.delta }}</span>
                <span class="ll-muted ll-small">{{ s.meta }}</span>
            </div>
            <ApexChart
                v-if="(s.spark ?? []).length > 1"
                class="ll-db__spark"
                :series="spark(s)"
                :height="32"
                :legend="{ show: false }"
                :tooltip="{ show: false }"
                :x-axis="hiddenAxis"
                :y-axis="hiddenAxis"
                :animation="false"
                :aria-label="`${s.label}, last ${periodLabel}`"
            />
        </section>
    </div>

    <div class="ll-db__row">
        <!-- Revenue -->
        <section class="ll-card ll-db__wide">
            <h2 class="ll-db__h">Monthly recurring revenue</h2>
            <p class="ll-muted ll-small">Last {{ periodLabel }}, from paid subscriptions.</p>
            <ApexChart
                v-if="trendRows.length > 1"
                :series="trendSeries"
                :height="240"
                :legend="{ show: false }"
                :tooltip="{ show: true, mode: 'index', format: (v) => money(v) }"
                :y-axis="{ grid: true, line: false, tickCount: 4 }"
                :x-axis="{ grid: false, rotate: 'auto' }"
                :aria-label="`Monthly recurring revenue, last ${periodLabel}`"
            />
            <p v-else class="ll-muted ll-db__empty">Not enough history yet: a point is recorded each day.</p>
        </section>

        <!-- Plan mix -->
        <section class="ll-card">
            <h2 class="ll-db__h">Tenants by plan</h2>
            <p class="ll-muted ll-small">{{ d.mix.paid }} of {{ d.mix.total }} on a paid plan · {{ d.mix.conversion }}% conversion</p>
            <ApexChart
                v-if="d.mix.total"
                :series="mixSeries"
                :height="180"
                :inner-radius="0.62"
                :legend="{ show: false }"
                :tooltip="{ show: true }"
                aria-label="Tenants by plan"
            />
            <ul class="ll-db__legend">
                <li v-for="s in segments" :key="s.name">
                    <span class="ll-db__swatch" :style="{ background: s.color }" /><!-- a per-plan colour: data, not style -->
                    <span>{{ s.name }}</span>
                    <span v-if="!s.paid" class="ll-muted ll-small">free</span>
                    <b>{{ s.count }}</b>
                </li>
            </ul>
        </section>
    </div>

    <div class="ll-db__row">
        <!-- Newest tenants -->
        <section class="ll-card ll-db__wide">
            <h2 class="ll-db__h">Newest tenants</h2>
            <ul v-if="d.recent.length" class="ll-db__list">
                <li v-for="t in d.recent" :key="t.id" class="ll-db__tenant" tabindex="0" @click="openTenant(t)" @keydown.enter="openTenant(t)">
                    <span class="ll-who">
                        <b>{{ t.name }}</b>
                        <span class="ll-muted ll-small">{{ t.sub }} · {{ t.created }}</span>
                    </span>
                    <span class="ll-chip" :data-tone="t.paid ? 'info' : undefined">{{ t.plan }}</span>
                    <span v-if="d.usage_label" class="ll-small ll-db__usage">
                        <template v-if="t.usage != null">{{ t.usage }}<span class="ll-muted"> / {{ t.cap || '∞' }} {{ d.usage_label.toLowerCase() }}</span></template>
                        <span v-else class="ll-muted">—</span>
                    </span>
                    <span class="ll-chip" :data-tone="t.status === 'Suspended' ? 'danger' : 'success'">{{ t.status }}</span>
                </li>
            </ul>
            <p v-else class="ll-muted ll-db__empty">No tenants yet.</p>
        </section>

        <!-- Feature reach -->
        <section class="ll-card">
            <h2 class="ll-db__h">Features</h2>
            <p class="ll-muted ll-small">Tenants whose plan includes each one.</p>
            <ul v-if="d.features.length" class="ll-db__features">
                <li v-for="f in d.features" :key="f.name">
                    <ApexIcon :name="f.icon" :size="16" class="ll-muted" />
                    <span class="ll-who"><span>{{ f.name }}</span><span class="ll-muted ll-small">{{ f.meta }}</span></span>
                    <b>{{ f.val }}</b>
                    <span class="ll-db__bar"><span :style="{ width: `${reach(f)}%` }" /></span><!-- the bar's length is data -->
                </li>
            </ul>
            <p v-else class="ll-muted ll-db__empty">No features in the catalogue.</p>
        </section>
    </div>

    <!-- Storage pool, when the app sells storage -->
    <section v-if="d.storage" class="ll-card ll-db__storage">
        <div class="ll-db__storage-head">
            <h2 class="ll-db__h">Storage sold</h2>
            <span class="ll-small"><b>{{ d.storage.committed.toLocaleString() }}</b> of {{ d.storage.pool.toLocaleString() }} MB · {{ d.storage.pct }}%</span>
        </div>
        <span class="ll-db__bar ll-db__bar--big" :data-tone="d.storage.pct >= 90 ? 'danger' : d.storage.pct >= 75 ? 'warn' : undefined">
            <span :style="{ width: `${d.storage.pct}%` }" /><!-- the bar's length is data -->
        </span>
    </section>
    </div>
</template>

<style scoped>
.ll-db {
    --ll-plan-1: var(--accent-primary);
    --ll-plan-2: var(--accent-success);
    --ll-plan-3: var(--accent-warning);
    --ll-plan-4: var(--accent-danger);
    --ll-plan-5: var(--fg-muted);
    --ll-plan-6: var(--border-default);
    --ll-plan-7: color-mix(in oklch, var(--accent-primary) 55%, var(--bg-surface));
    --ll-plan-8: color-mix(in oklch, var(--accent-success) 55%, var(--bg-surface));
}
.ll-db :deep(.apex-cht) {
    --apex-cht-series-1: var(--ll-plan-1);
    --apex-cht-series-2: var(--ll-plan-2);
    --apex-cht-series-3: var(--ll-plan-3);
    --apex-cht-series-4: var(--ll-plan-4);
    --apex-cht-series-5: var(--ll-plan-5);
    --apex-cht-series-6: var(--ll-plan-6);
    --apex-cht-series-7: var(--ll-plan-7);
    --apex-cht-series-8: var(--ll-plan-8);
}
.ll-db__period { display: flex; justify-content: flex-end; margin-block-end: 1rem; }
.ll-db__kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); gap: 1rem; margin-block-end: 1rem; }
.ll-db__kpi { display: flex; flex-direction: column; gap: 0.4rem; }
.ll-db__kpi-top { display: flex; align-items: center; gap: 0.5rem; }
.ll-db__kpi-icon { display: inline-grid; place-items: center; width: 2rem; height: 2rem; border-radius: var(--r-md); background: color-mix(in oklch, var(--accent-primary) 12%, transparent); color: var(--accent-primary); }
.ll-db__kpi-value { font-size: var(--t-2xl); font-weight: 650; color: var(--fg-default); }
.ll-db__kpi-foot { display: flex; align-items: center; gap: 0.5rem; }
.ll-db__spark { color: var(--accent-primary); margin-block-start: 0.25rem; }
.ll-db__row { display: grid; grid-template-columns: 2fr 1fr; gap: 1rem; margin-block-end: 1rem; }
@media (max-width: 64rem) { .ll-db__row { grid-template-columns: 1fr; } }
.ll-db__h { margin: 0 0 0.15rem; font-size: var(--t-md); font-weight: 600; color: var(--fg-default); }
.ll-db__empty { padding: 2rem 0; text-align: center; }
.ll-db__legend, .ll-db__list, .ll-db__features { list-style: none; margin: 0.75rem 0 0; padding: 0; display: grid; gap: 0.5rem; }
.ll-db__legend li { display: grid; grid-template-columns: auto 1fr auto auto; align-items: center; gap: 0.5rem; font-size: var(--t-sm); }
.ll-db__swatch { width: 0.7rem; height: 0.7rem; border-radius: var(--r-full); }
.ll-db__tenant { display: grid; grid-template-columns: 1fr auto auto auto; align-items: center; gap: 0.75rem; padding: 0.55rem 0.6rem; border-radius: var(--r-md); cursor: pointer; }
.ll-db__tenant:hover, .ll-db__tenant:focus-visible { background: var(--bg-muted); outline: none; }
.ll-db__usage { min-width: 7rem; text-align: right; }
.ll-db__features li { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: 0.25rem 0.6rem; font-size: var(--t-sm); }
.ll-db__features .ll-db__bar { grid-column: 2 / -1; }
.ll-db__bar { display: block; height: 0.35rem; border-radius: var(--r-full); background: var(--bg-muted); overflow: hidden; }
.ll-db__bar > span { display: block; height: 100%; border-radius: inherit; background: var(--accent-primary); }
.ll-db__bar--big { height: 0.6rem; margin-block-start: 0.75rem; }
.ll-db__bar[data-tone="warn"] > span { background: var(--accent-warning); }
.ll-db__bar[data-tone="danger"] > span { background: var(--accent-danger); }
.ll-db__storage { margin-block-end: 1rem; }
.ll-db__storage-head { display: flex; justify-content: space-between; align-items: baseline; gap: 1rem; }
</style>
