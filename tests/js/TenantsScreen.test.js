import { describe, it, expect, vi, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { reactive, h, resolveComponent, nextTick } from 'vue';
import { ApexUI } from '@exorgroup/apex-ui';

const page = reactive({ props: {
    auth: { user: { id: 1 }, can: { landlord_tenants: 'crudph' }, canCustom: { landlord_tenants: ['suspend', 'bill', 'impersonate'] } },
    flash: {}, landlordCurrency: { code: 'EUR', symbol: '€' }, landlordOwnerPassword: null,
}, url: '/tenants' });
vi.mock('@inertiajs/vue3', async (original) => ({ ...(await original()), usePage: () => page, router: { get: vi.fn(), post: vi.fn(), delete: vi.fn(), visit: vi.fn() } }));
globalThis.route = (name, param) => `/${name}${param !== undefined ? `/${typeof param === 'object' ? Object.values(param).join('/') : param}` : ''}`;

const { default: TenantsScreen } = await import('../../resources/js/Screens/Tenants/TenantsScreen.vue');
const { default: TenantDetail } = await import('../../resources/js/Screens/Tenants/TenantDetail.vue');
const { default: SubscribeTenantDialog } = await import('../../resources/js/Screens/Tenants/SubscribeTenantDialog.vue');

const mounted = [];
function mountWith(component, props) {
    const Host = { render: () => [h(component, props), h(resolveComponent('ApexAlert'))] };
    const w = mount(Host, { global: { plugins: [[ApexUI, { can: () => true }]] }, attachTo: document.body });
    mounted.push(w);

    return w;
}
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); document.body.innerHTML = ''; page.props.landlordOwnerPassword = null; });

const row = (over) => ({ id: 'acme', company: 'Acme Ltd', domain: 'acme', plan: 'Pro', cycle: 'annual', ok: true, suspended: false, usage: { users: 3, storage: 25.06 }, licence: { state: 'active' }, ...over });

describe('TenantsScreen', () => {
    it('shows usage (a data size with its unit) and the most pressing status', () => {
        const tenants = { data: [
            row(),
            row({ id: 'b', company: 'Beta', suspended: true, licence: { state: 'lapsed' } }),
            row({ id: 'c', company: 'Gamma', ok: false }),
            row({ id: 'd', company: 'Delta', licence: { state: 'grace' } }),
        ], total: 4, per_page: 10, current_page: 1 };
        const text = mountWith(TenantsScreen, { tenants, resourceColumns: [{ key: 'users', label: 'Users', unit: 'users' }, { key: 'storage', label: 'Storage', unit: 'MB' }] }).text();
        expect(text).toContain('25.06 MB');
        expect(text).toContain('annual');
        expect(text).toContain('Suspended');     // over "Unpaid"
        expect(text).toContain('Unreachable');
        expect(text).toContain('Payment due');
    });

    it('offers suspend only with the custom permission', () => {
        page.props.auth.canCustom = {};
        const w = mountWith(TenantsScreen, { tenants: { data: [row()], total: 1, per_page: 10, current_page: 1 } });
        expect(w.find('button[aria-label="Suspend"]').exists()).toBe(false);
        page.props.auth.canCustom = { landlord_tenants: ['suspend', 'bill', 'impersonate'] };
    });
});

describe('TenantDetail', () => {
    const tenant = { id: 'acme', company: 'Acme Ltd', domains: ['acme'], db_name: 'tenantacme' };

    it('shows the owner\'s one-time password once, right after provisioning', () => {
        page.props.landlordOwnerPassword = { email: 'owner@acme.test', password: 'Xy7-secret' };
        const text = mountWith(TenantDetail, { tenant, db: { ok: true, users: 2, migrations: 9, tables: 14 }, resourceLabels: { users: 'Users' } }).text();
        expect(text).toContain('Xy7-secret');
        expect(text).toContain('owner@acme.test');
        expect(text).toContain('Users');
    });

    it('a cancelling subscription offers Resume, an active one Cancel', () => {
        const base = { tenant, db: { ok: true } };
        expect(mountWith(TenantDetail, { ...base, subscription: { status: 'active', plan: 'Pro', cycle: 'monthly', on_grace_period: true, ends_at: '2027-01-31', addons: [] } }).text()).toContain('Resume');
        expect(mountWith(TenantDetail, { ...base, subscription: { status: 'active', plan: 'Pro', cycle: 'monthly', on_grace_period: false, addons: [] } }).text()).toContain('Cancel');
    });
});

describe('SubscribeTenantDialog', () => {
    it('quantities start at what the plan includes, and say the price above it', async () => {
        const plans = [{ id: 2, name: 'Starter', is_free: false, price_monthly: 19, price_annual: 190,
            resources: [{ key: 'users', label: 'Users', unit: 'users', included: 5, max: 25, addonable: true, tiers: [{ up_to: 5, unit_price: 0 }, { up_to: 25, unit_price: 4 }] }] }];
        /* Opened after mounting, as on the page: the dialog fills itself when it opens. */
        const Host = { data: () => ({ open: false }), render() { return [h(SubscribeTenantDialog, { open: this.open, tenant: { id: 'acme' }, plans }), h(resolveComponent('ApexAlert'))]; } };
        const host = mount(Host, { global: { plugins: [[ApexUI, { can: () => true }]] }, attachTo: document.body });
        mounted.push(host);
        host.vm.open = true;
        await nextTick(); await flushPromises();

        expect(document.body.textContent).toContain('5 included, then €4.00 each, at most 25');
        const qty = [...document.querySelectorAll('.apex-form input')].find((i) => i.value === '5');
        expect(qty, 'the users quantity starts at 5').toBeTruthy();
    });
});
