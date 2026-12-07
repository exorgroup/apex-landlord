import { describe, it, expect, vi, afterEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { reactive, h } from 'vue';
import { ApexUI } from '@exorgroup/apex-ui';

const page = reactive({ props: { auth: { can: {}, canCustom: {} }, flash: {}, landlordCurrency: { code: 'EUR', symbol: '€' } }, url: '/dashboard' });
const router = { get: vi.fn(), visit: vi.fn() };
vi.mock('@inertiajs/vue3', async (original) => ({ ...(await original()), usePage: () => page, router }));
globalThis.route = (name, param) => `/${name}${param !== undefined ? `/${param}` : ''}`;

const { default: DashboardScreen } = await import('../../resources/js/Screens/Dashboard/DashboardScreen.vue');

const dashboard = (over = {}) => ({
    period: '90d',
    stats: [{ key: 'tenants', label: 'Tenants', value: '3', icon: 'apartment', delta: '+2', dir: 'up', meta: 'this period', spark: [1, 2, 3] }],
    trend: { labels: ['2026-12-06'], revenue: [68], paid: [2] },
    mix: { segments: [{ name: 'Free', count: 1, paid: false }, { name: 'Pro', count: 2, paid: true }], free: 1, paid: 2, total: 3, conversion: 67 },
    recent: [{ id: 'acme', name: 'Acme Ltd', sub: 'acme', plan: 'Pro', paid: true, usage: 4, cap: 20, status: 'Active', created: '2026-12-07' }],
    features: [{ name: 'Reports', meta: 'in 2 plans', val: 2, icon: 'bolt' }],
    storage: null,
    usage_label: 'Users',
    ...over,
});

const mounted = [];
const mountWith = (props) => { const w = mount({ render: () => h(DashboardScreen, props) }, { global: { plugins: [[ApexUI, {}]] }, attachTo: document.body }); mounted.push(w); return w; };
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); document.body.innerHTML = ''; router.get.mockClear(); router.visit.mockClear(); });

describe('DashboardScreen', () => {
    it('shows the headline numbers, the mix in words, usage against the cap and the features', () => {
        const text = mountWith({ dashboard: dashboard() }).text();
        expect(text).toContain('+2');
        expect(text).toContain('2 of 3 on a paid plan · 67% conversion');
        expect(text).toContain('4 / 20 users');
        expect(text).toContain('in 2 plans');
    });

    it('with one day of history says so instead of drawing a trend', () => {
        expect(mountWith({ dashboard: dashboard() }).text()).toContain('Not enough history yet');
    });

    it('a legend swatch and its slice share a palette position', () => {
        const w = mountWith({ dashboard: dashboard() });
        const swatches = w.findAll('.ll-db__swatch').map((s) => s.attributes('style'));
        expect(swatches[0]).toContain('--ll-plan-1');
        expect(swatches[1]).toContain('--ll-plan-2');
    });

    it('the storage gauge appears only when the app sells storage, and warns when nearly full', () => {
        expect(mountWith({ dashboard: dashboard() }).text()).not.toContain('Storage sold');
        const w = mountWith({ dashboard: dashboard({ storage: { pool: 1000, committed: 950, pct: 95 } }) });
        expect(w.text()).toContain('Storage sold');
        expect(w.find('.ll-db__bar--big').attributes('data-tone')).toBe('danger');
    });

    it('a tenant row opens the tenant', async () => {
        const w = mountWith({ dashboard: dashboard() });
        await w.find('.ll-db__tenant').trigger('click');
        expect(router.visit).toHaveBeenCalledWith('/landlord.tenants.show/acme');
    });
});
