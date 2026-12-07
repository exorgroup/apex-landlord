import { describe, it, expect, vi, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { reactive, h, resolveComponent } from 'vue';
import { ApexUI } from '@exorgroup/apex-ui';

/* The page Inertia would hand the screen, and a recorder for its visits. */
const page = reactive({ props: { auth: { can: {}, canCustom: {} }, flash: {} }, url: '/catalog/features' });
const visits = [];

vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original()),
    usePage: () => page,
    router: {
        get: (...a) => visits.push(['get', ...a]),
        post: (...a) => visits.push(['post', ...a]),
        delete: (...a) => visits.push(['delete', ...a]),
        visit: (...a) => visits.push(['visit', ...a]),
    },
}));

globalThis.route = (name, param) => `/${name}${param !== undefined ? `/${param}` : ''}`;

const { default: FeaturesScreen } = await import('../../resources/js/Screens/Catalog/FeaturesScreen.vue');

const features = {
    data: [
        { id: 1, key: 'reports', label: 'Reports', type: 'boolean', unit: null, section: 'Insight', globally_enabled: true, sort_order: 1 },
        { id: 2, key: 'retention', label: 'Data retention', type: 'number', unit: 'days', section: null, globally_enabled: false, sort_order: 2 },
    ],
    total: 2, per_page: 10, current_page: 1,
};
const rules = { key: 'required|string|max:64|regex:/^[a-z][a-z0-9_]*$/', label: 'required|string|max:255', type: 'required|in:boolean,number', sort_order: 'integer|min:0' };

const mounted = [];

/** The screen plus the one <ApexAlert> the layout mounts (confirm / report dialogs draw there). */
function mountScreen(can) {
    page.props.auth.can = can;
    visits.length = 0;

    const Host = {
        render: () => [
            h(FeaturesScreen, { features, filters: {}, types: ['boolean', 'number'], rules }),
            h(resolveComponent('ApexAlert')),
        ],
    };

    const wrapper = mount(Host, {
        global: { plugins: [[ApexUI, { can: (action, resource) => (page.props.auth.can[resource] ?? '').includes(action[0]) }]] },
        attachTo: document.body,
    });
    mounted.push(wrapper);

    return wrapper;
}

// Unmount before clearing the body: Vue must not patch nodes a test already threw away.
afterEach(() => {
    mounted.splice(0).forEach((w) => w.unmount());
    document.body.innerHTML = '';
});

describe('FeaturesScreen', () => {
    it('lists the features with their key, type, unit and kill-switch state', () => {
        const text = mountScreen({ landlord_catalog: 'crudph' }).text();

        expect(text).toContain('Reports');
        expect(text).toContain('reports');
        expect(text).toContain('Data retention');
        expect(text).toContain('days');
        expect(text).toContain('Enabled');
        expect(text).toContain('Disabled for all');
    });

    it('shows only the actions the operator is allowed', () => {
        const full = mountScreen({ landlord_catalog: 'crudph' });
        expect(full.findAll('button[aria-label="Archive"]').length).toBe(2);
        expect(full.findAll('button[aria-label="Edit"]').length).toBe(2);

        const readOnly = mountScreen({ landlord_catalog: 'r' });
        expect(readOnly.findAll('button[aria-label="Archive"]').length).toBe(0);
        expect(readOnly.findAll('button[aria-label="View"]').length).toBe(2);
    });

    it('opens one modal form with the Form Request\'s fields for create', async () => {
        const w = mountScreen({ landlord_catalog: 'crudph' });
        w.findComponent(FeaturesScreen).vm.openCreate();
        await flushPromises();

        const text = document.body.textContent;
        expect(text).toContain('New Feature');
        for (const label of ['Label', 'Key', 'Type', 'Unit', 'Section', 'Sort order', 'Description']) {
            expect(text).toContain(label);   // Unit for every type: an on/off feature can count something too
        }
    });

    it('asks before flipping the kill switch, and posts nothing until answered', async () => {
        const w = mountScreen({ landlord_catalog: 'crudph' });
        await w.find('button[aria-label="Disable for all tenants"]').trigger('click');
        await flushPromises();

        expect(document.body.textContent).toContain('Disable “Reports” for every tenant?');
        expect(visits.some(([verb]) => verb === 'post')).toBe(false);
    });

    it('sends search to the server, debounced', async () => {
        vi.useFakeTimers();
        const w = mountScreen({ landlord_catalog: 'crudph' });
        await w.find('.ll-search input').setValue('rep');
        vi.advanceTimersByTime(350);
        vi.useRealTimers();

        const get = visits.find(([verb]) => verb === 'get');
        expect(get[1]).toBe('/landlord.features.index');
        expect(get[2]).toMatchObject({ search: 'rep', page: 1 });
    });
});
