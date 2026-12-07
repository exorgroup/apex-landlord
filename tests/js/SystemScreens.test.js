import { describe, it, expect, vi, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { reactive, h, resolveComponent } from 'vue';
import { ApexUI } from '@exorgroup/apex-ui';

const page = reactive({ props: { auth: { can: { landlord_email_templates: 'crudph', landlord_legal: 'crudph' }, canCustom: {} }, flash: {}, landlordCurrency: { code: 'GBP', symbol: '£' } }, url: '/' });
vi.mock('@inertiajs/vue3', async (original) => ({ ...(await original()), usePage: () => page, router: { get: vi.fn(), post: vi.fn(), visit: vi.fn() } }));
globalThis.route = (name, param) => `/${name}${param !== undefined ? `/${param}` : ''}`;

const { default: EmailTemplatesScreen } = await import('../../resources/js/Screens/System/EmailTemplatesScreen.vue');
const { default: LegalDocumentEditor } = await import('../../resources/js/Screens/System/LegalDocumentEditor.vue');
const { default: InvoicesScreen } = await import('../../resources/js/Screens/Billing/InvoicesScreen.vue');

const mounted = [];
function mountWith(component, props) {
    const Host = { render: () => [h(component, props), h(resolveComponent('ApexAlert'))] };
    const w = mount(Host, { global: { plugins: [[ApexUI, { can: () => true }]] }, attachTo: document.body });
    mounted.push(w);

    return w;
}
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); document.body.innerHTML = ''; });

const templates = {
    data: [{ id: 1, key: 'signup_verification', name: 'Signup verification', subject: 'Confirm {{ app }}', body: '<p>Hi</p>', variables: [{ token: 'company', label: 'Company name' }] }],
    total: 1, per_page: 10, current_page: 1,
};

describe('EmailTemplatesScreen', () => {
    it('editing a template lists its placeholders, {{ app }} included', async () => {
        const w = mountWith(EmailTemplatesScreen, { templates });
        await w.find('button[aria-label="Edit"]').trigger('click');
        await flushPromises();
        expect(document.body.textContent).toContain('{{ app }}');
        expect(document.body.textContent).toContain('{{ company }}');
        expect(document.body.textContent).toContain('Company name');
    });

    it('without update permission it is view-only (no save button)', async () => {
        page.props.auth.can.landlord_email_templates = 'r';
        const w = mountWith(EmailTemplatesScreen, { templates });
        await w.find('button[aria-label="View"]').trigger('click');
        await flushPromises();
        expect(document.body.textContent).toContain('Email Template');
        expect(document.body.textContent).not.toContain('Save changes');
        page.props.auth.can.landlord_email_templates = 'crudph';
    });
});

describe('LegalDocumentEditor', () => {
    const doc = { key: 'terms', label: 'Terms and Conditions', title: 'Terms', version: '1.0', effective_date: null, body: '<p>x</p>', public_path: '/legal/terms' };

    it('the published version is corrected in place', () => {
        mountWith(LegalDocumentEditor, { doc: { ...doc, published: true } });
        expect(document.body.textContent).toContain('Saving corrects version 1.0 in place');
    });

    it('a document never published says saving publishes it', () => {
        mountWith(LegalDocumentEditor, { doc: { ...doc, published: false } });
        expect(document.body.textContent).toContain('Saving publishes version 1.0');
    });

    it('a new version string says saving publishes it', async () => {
        mountWith(LegalDocumentEditor, { doc: { ...doc, published: true } });
        const version = [...document.querySelectorAll('.apex-form input')].find((i) => i.value === '1.0');
        version.value = '1.1';
        version.dispatchEvent(new Event('input'));
        await flushPromises();
        expect(document.body.textContent).toContain('Saving publishes version 1.1');
    });
});

describe('InvoicesScreen', () => {
    it('shows amounts in the landlord currency and links the PDF', () => {
        const w = mountWith(InvoicesScreen, { invoices: [
            { id: 'in_1', number: 'A-0001', tenant: 'Acme', tenant_id: 'acme', subtotal: 100, tax: 18, total: 118, status: 'paid', date: '2026-11-03', pdf: 'https://x/pdf', url: 'https://x/inv' },
        ] });
        expect(w.text()).toContain('£118.00');
        expect(w.text()).toContain('£18.00');
        expect(w.find('a[href="https://x/pdf"]').exists()).toBe(true);
    });
});
