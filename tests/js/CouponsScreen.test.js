import { describe, it, expect, vi, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { reactive, h, resolveComponent } from 'vue';
import { ApexUI } from '@exorgroup/apex-ui';

const page = reactive({ props: { auth: { can: { landlord_coupons: 'crudph' }, canCustom: {} }, flash: {} }, url: '/coupons' });
vi.mock('@inertiajs/vue3', async (original) => ({ ...(await original()), usePage: () => page, router: { get: vi.fn(), post: vi.fn(), delete: vi.fn() } }));
globalThis.route = (name, param) => `/${name}${param !== undefined ? `/${param}` : ''}`;

const { default: CouponsScreen } = await import('../../resources/js/Screens/Billing/CouponsScreen.vue');

const coupons = {
    data: [
        { id: 1, code: 'LAUNCH20', name: 'Launch', discount_type: 'percent', percent_off: '20.00', amount_off: null, currency: 'eur', duration: 'repeating', duration_in_months: 3, max_redemptions: 100, is_active: true, expires_at: null, plan_ids: [], used: 7 },
        { id: 2, code: 'TENOFF', name: 'Ten off', discount_type: 'amount', percent_off: null, amount_off: 1000, currency: 'eur', duration: 'once', duration_in_months: null, max_redemptions: null, is_active: false, expires_at: '2027-01-31', plan_ids: [2], used: null },
    ],
    total: 2, per_page: 10, current_page: 1,
};
const mounted = [];

function mountScreen() {
    const Host = { render: () => [h(CouponsScreen, { coupons, plans: [{ id: 2, name: 'Starter' }], rules: {}, currency: { code: 'eur', symbol: '€' } }), h(resolveComponent('ApexAlert'))] };
    const w = mount(Host, { global: { plugins: [[ApexUI, { can: () => true }]] }, attachTo: document.body });
    mounted.push(w);

    return w;
}

afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); document.body.innerHTML = ''; });

describe('CouponsScreen', () => {
    it('shows discounts, durations, plan restriction, Stripe usage and expiry in words', () => {
        const text = mountScreen().text();
        expect(text).toContain('20%');
        expect(text).toContain('€10.00');
        expect(text).toContain('3 months');
        expect(text).toContain('All plans');
        expect(text).toContain('Starter');
        expect(text).toContain('7 / 100');
        expect(text).toContain('until 2027-01-31');
    });

    it('editing a fixed-amount coupon shows the amount in the currency, not cents, and no months', async () => {
        const w = mountScreen();
        await w.findAll('button[aria-label="Edit"]')[1].trigger('click');
        await flushPromises();

        const amount = document.querySelector('.apex-form input[inputmode="decimal"], .apex-form input[type="number"]');
        expect(document.body.textContent).toContain('Amount off (€)');
        expect(document.body.textContent).not.toContain('Percent off');
        expect(document.body.textContent).not.toContain('Months');
        expect(amount?.value).toMatch(/^10(\.0+)?$/);
        expect(document.body.textContent).toContain('Changing the discount creates a new Stripe coupon');
    });

    it('a repeating coupon asks for months', async () => {
        const w = mountScreen();
        await w.findAll('button[aria-label="Edit"]')[0].trigger('click');
        await flushPromises();
        expect(document.body.textContent).toContain('Months');
        expect(document.body.textContent).toContain('Percent off');
    });
});
