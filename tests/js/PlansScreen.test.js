import { describe, it, expect, vi, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { reactive, h, resolveComponent } from 'vue';
import { ApexUI } from '@exorgroup/apex-ui';

const page = reactive({ props: { auth: { user: { id: 1 }, can: { landlord_plans: 'crudph' }, canCustom: {} }, flash: {}, landlordCurrency: { code: 'EUR', symbol: '€' } }, url: '/plans' });
vi.mock('@inertiajs/vue3', async (original) => ({ ...(await original()), usePage: () => page, router: { get: vi.fn(), post: vi.fn(), delete: vi.fn() } }));
globalThis.route = (name, param) => `/${name}${param !== undefined ? `/${param}` : ''}`;

const { default: PlansScreen } = await import('../../resources/js/Screens/Billing/PlansScreen.vue');
const { default: TierEditor } = await import('../../resources/js/Components/TierEditor.vue');

const resourceDefs = [{ key: 'users', label: 'Users', unit: 'users' }, { key: 'storage', label: 'Storage', unit: 'GB' }];
const plans = {
    data: [
        { id: 1, name: 'Free', slug: 'free', is_free: true, is_custom: false, is_published: true, base_price_monthly: '0.00', base_price_annual: '0.00', tenants: 4, features: {}, resources: { users: { tiers: [{ up_to: 3, unit_price: 0 }] } } },
        { id: 2, name: 'Starter', slug: 'starter', is_free: false, is_custom: false, is_published: false, is_popular: true, base_price_monthly: '19.00', base_price_annual: '190.00', tenants: 0, features: {},
            resources: { users: { tiers: [{ up_to: 5, unit_price: 0 }, { up_to: 25, unit_price: 4 }] }, storage: { tiers: [{ up_to: 10, unit_price: 0 }, { up_to: null, unit_price: 0.5 }] } } },
        { id: 3, name: 'Enterprise', slug: 'enterprise', is_free: false, is_custom: true, is_published: true, base_price_monthly: '0.00', base_price_annual: '0.00', tenants: 0, features: {}, resources: {} },
    ],
    total: 3, per_page: 10, current_page: 1,
};

const mounted = [];
function mountWith(component, props) {
    const Host = { render: () => [h(component, props), h(resolveComponent('ApexAlert'))] };
    const w = mount(Host, { global: { plugins: [[ApexUI, { can: () => true }]] }, attachTo: document.body });
    mounted.push(w);

    return w;
}
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); document.body.innerHTML = ''; });

describe('PlansScreen', () => {
    it('says what each plan costs and includes, in words', () => {
        const text = mountWith(PlansScreen, { plans, resourceDefs, featureDefs: [] }).text();
        expect(text).toContain('Free');
        expect(text).toContain('€19.00/mo · €190.00/yr');
        expect(text).toContain('Contact sales');
        expect(text).toContain('5 users (max 25)');
        expect(text).toContain('10 GB + more');
        expect(text).toContain('Draft');
        expect(text).toContain('Popular');
    });

    it('offers access codes on custom plans only', () => {
        const w = mountWith(PlansScreen, { plans, resourceDefs, featureDefs: [] });
        const rows = w.findAll('tbody tr');
        expect(rows[2].find('button[aria-label="Access codes"]').exists()).toBe(true);
        expect(rows[1].find('button[aria-label="Access codes"]').exists()).toBe(false);
    });
});

describe('TierEditor', () => {
    it('reads the tiers back in words: included, each, unlimited, capped', () => {
        const text = mountWith(TierEditor, { label: 'Users', unit: 'users', modelValue: [{ up_to: 5, unit_price: 0 }, { up_to: 25, unit_price: 4 }] }).text();
        expect(text).toContain('first 5 users: included');
        expect(text).toContain('6–25 users: €4.00 each · no more than 25');

        const open = mountWith(TierEditor, { label: 'Storage', unit: 'GB', modelValue: [{ up_to: 10, unit_price: 0 }, { up_to: null, unit_price: 0.5 }] }).text();
        expect(open).toContain('above 10 GB: €0.50 each');
    });

    it('adding a tier under an open top tier gives that tier a bound', async () => {
        const w = mountWith(TierEditor, { label: 'Storage', unit: 'GB', modelValue: [{ up_to: 10, unit_price: 0 }, { up_to: null, unit_price: 0.5 }] });
        const editor = w.findComponent(TierEditor);
        await w.findAll('button').find((b) => b.text().includes('Add tier')).trigger('click');
        await flushPromises();
        expect(editor.emitted('update:modelValue')[0][0]).toEqual([{ up_to: 10, unit_price: 0 }, { up_to: 20, unit_price: 0.5 }, { up_to: null, unit_price: 0 }]);
    });

    it('no tiers: not offered', () => {
        expect(mountWith(TierEditor, { label: 'Users', modelValue: [] }).text()).toContain('Not offered on this plan.');
    });
});
