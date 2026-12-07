import { describe, it, expect, vi, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { reactive, h, resolveComponent } from 'vue';
import { ApexUI } from '@exorgroup/apex-ui';

const page = reactive({ props: { auth: { can: {}, canCustom: {} }, flash: {}, landlordCurrency: { code: 'EUR', symbol: '€' } }, url: '/signup' });
vi.mock('@inertiajs/vue3', async (original) => ({ ...(await original()), usePage: () => page, router: { get: vi.fn(), post: vi.fn(), put: vi.fn(), visit: vi.fn() } }));
vi.mock('axios', () => ({ default: { post: vi.fn(async () => ({ data: { charge: 6, scheduled: [] } })) } }));
globalThis.route = (name, param) => `/${name}${param !== undefined ? `/${typeof param === 'object' ? Object.values(param).join('/') : param}` : ''}`;

const { graduatedPrice } = await import('../../resources/js/composables/pricing.js');
const { default: SignupScreen } = await import('../../resources/js/Screens/Signup/SignupScreen.vue');
const { default: TenantBillingScreen } = await import('../../resources/js/Screens/Billing/TenantBillingScreen.vue');
const { LandlordPlugin } = await import('../../resources/js/plugin.js');

const mounted = [];
function mountWith(component, props, plugins = []) {
    const Host = { render: () => [h(component, props), h(resolveComponent('ApexAlert'))] };
    const w = mount(Host, { global: { plugins: [[ApexUI, {}], ...plugins] }, attachTo: document.body });
    mounted.push(w);

    return w;
}
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); document.body.innerHTML = ''; });

describe('graduatedPrice', () => {
    const tiers = [{ up_to: 5, unit_price: 0 }, { up_to: 25, unit_price: 4 }, { up_to: null, unit_price: 3 }];
    it('charges each unit at its own bracket\'s price', () => {
        expect(graduatedPrice(tiers, 5)).toBe(0);            // the free band
        expect(graduatedPrice(tiers, 8)).toBe(12);           // 3 × 4
        expect(graduatedPrice(tiers, 30)).toBe(20 * 4 + 5 * 3);
        expect(graduatedPrice([], 10)).toBe(0);
    });
});

const plans = [
    { id: 1, slug: 'free', name: 'Free', is_free: true, price_monthly: 0, price_annual: 0, features: [], resources: [{ key: 'users', label: 'Users', unit: 'users', included: 3, cap: 3, tiers: [{ up_to: 3, unit_price: 0 }] }] },
    { id: 2, slug: 'starter', name: 'Starter', is_free: false, price_monthly: 19, price_annual: 190, features: [{ key: 'reports', label: 'Reports', type: 'boolean' }],
        resources: [{ key: 'users', label: 'Users', unit: 'users', included: 5, cap: 25, tiers: [{ up_to: 5, unit_price: 0 }, { up_to: 25, unit_price: 4 }] }] },
];

describe('SignupScreen', () => {
    it('cannot leave the account step until it is complete and the Terms are accepted', async () => {
        const w = mountWith(SignupScreen, { plans, legal: { privacy: '/legal/privacy' } });
        const cont = () => w.findAll('button').find((b) => b.text().includes('Continue'));
        expect(cont().attributes('disabled')).toBeDefined();
        expect(w.text()).toContain('Privacy Policy');
    });

    it('takes the company as the workspace address until the visitor types one', async () => {
        const w = mountWith(SignupScreen, { plans, centralDomain: 'example.test' });
        const company = w.findAll('input').find((i) => i.attributes('autocomplete') === 'organization');
        await company.setValue('Acme & Sons Ltd');
        await flushPromises();
        expect(w.findAll('input').some((i) => i.element.value === 'acme-sons-ltd')).toBe(true);
        expect(w.text()).toContain('.example.test');
    });
});

describe('TenantBillingScreen', () => {
    const base = {
        plan: { name: 'Pro', status: 'none', limits: { users: 20, storage: 50 }, storage_unit: 'GB', storage_key: 'storage', labels: { users: 'Seats' } },
        billing: { invoices: [] },
    };

    it('names the limits, gives storage its unit and says when there is no subscription', () => {
        const text = mountWith(TenantBillingScreen, base).text();
        expect(text).toContain('Seats');
        expect(text).toContain('50 GB');
        expect(text).toContain('Not subscribed');
        expect(text).not.toContain('Billing details');        // not the owner
    });

    it('a suspended workspace says why', () => {
        expect(mountWith(TenantBillingScreen, { ...base, suspended: true, suspendedReason: 'Unpaid invoice.' }).text()).toContain('Unpaid invoice.');
    });

    it('the host can reword the texts (LandlordPlugin `t`)', () => {
        const t = (key, text) => (key === 'billing.index.plan_title' ? 'Your subscription' : text);
        expect(mountWith(TenantBillingScreen, base, [[LandlordPlugin, { t }]]).text()).toContain('Your subscription');
    });
});
