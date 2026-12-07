import { describe, it, expect, vi, afterEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { reactive, h, resolveComponent } from 'vue';
import { ApexUI } from '@exorgroup/apex-ui';

const page = reactive({ props: { auth: { user: { id: 1 }, can: { landlord_operators: 'crudph' }, canCustom: {} }, flash: {} }, url: '/users' });
vi.mock('@inertiajs/vue3', async (original) => ({ ...(await original()), usePage: () => page, router: { get: vi.fn(), post: vi.fn(), delete: vi.fn() } }));
globalThis.route = (name, param) => `/${name}${param !== undefined ? `/${param}` : ''}`;

const { default: OperatorsScreen } = await import('../../resources/js/Screens/Administration/OperatorsScreen.vue');

const users = {
    data: [
        { id: 1, name: 'Ann', email: 'ann@example.com', groups: ['Landlord Administrators'], blocked: false, is_admin: true },
        { id: 2, name: 'Bob', email: 'bob@example.com', groups: ['Support'], blocked: true, is_admin: false },
    ],
    total: 2, per_page: 10, current_page: 1,
};
const mounted = [];
function mountScreen(extra = {}) {
    const Host = { render: () => [h(OperatorsScreen, { users, assignableGroups: ['Support'], ...extra }), h(resolveComponent('ApexAlert'))] };
    const w = mount(Host, { global: { plugins: [[ApexUI, { can: () => true }]] }, attachTo: document.body });
    mounted.push(w);

    return w;
}
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); document.body.innerHTML = ''; });

const rowButtons = (w, i) => w.findAll('tbody tr')[i].findAll('button').map((b) => b.attributes('aria-label'));

describe('OperatorsScreen', () => {
    it('marks you, shows groups and blocked status', () => {
        const text = mountScreen({ canAssignAdmin: true }).text();
        expect(text).toContain('(you)');
        expect(text).toContain('Support');
        expect(text).toContain('Blocked');
    });

    it('you cannot block or delete yourself', () => {
        const mine = rowButtons(mountScreen({ canAssignAdmin: true }), 0);
        expect(mine).toContain('Edit');
        expect(mine).not.toContain('Block');
        expect(mine).not.toContain('Delete');
    });

    it('a non-administrator only views an administrator, and may unblock others', () => {
        const w = mountScreen({ canAssignAdmin: false });
        expect(rowButtons(w, 0)).toEqual(['View']);
        expect(rowButtons(w, 1)).toEqual(expect.arrayContaining(['Edit', 'Unblock', 'Delete']));
    });
});
