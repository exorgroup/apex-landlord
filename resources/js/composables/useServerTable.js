import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';

/**
 * A server-driven ApexDataTable (lazy): search, sort and page live in the URL's query string
 * (`search`, `sort`, `direction`, `perPage`, `page`, as the landlord controllers read them), so a
 * view is shareable and the server paginates. Search is debounced.
 *
 *     const table = useServerTable('landlord.features.index', () => props.features, props.filters, 'sort_order');
 *     <ApexDataTable lazy :rows="table.rows.value" … @page="table.onPage" @sort="table.onSort" />
 *
 * @param {string} routeName      the index route
 * @param {() => object} page     the current Laravel paginator (per_page, current_page)
 * @param {object} filters        the controller's echoed filters
 * @param {string} defaultSort    the sort when none is chosen
 * @param {() => object} [extra]  more query parameters to keep (a host screen's own filters)
 */
export function useServerTable(routeName, page, filters = {}, defaultSort = 'id', extra = () => ({})) {
    const search = ref(filters.search ?? '');
    const rows = ref(page().per_page ?? 10);
    const first = ref(((page().current_page ?? 1) - 1) * rows.value);
    const sortField = ref(filters.sort ?? defaultSort);
    const sortOrder = ref(filters.direction === 'desc' ? -1 : 1);

    function reload(overrides = {}) {
        router.get(route(routeName), {
            ...extra(),
            search: search.value || undefined,
            sort: sortField.value || undefined,
            direction: sortOrder.value === -1 ? 'desc' : 'asc',
            perPage: rows.value,
            page: Math.floor(first.value / rows.value) + 1,
            ...overrides,
        }, { preserveState: true, preserveScroll: true, replace: true });
    }

    let timer;
    watch(search, () => {
        clearTimeout(timer);
        timer = setTimeout(() => { first.value = 0; reload({ page: 1 }); }, 300);
    });

    function onPage(e) {
        first.value = e.first;
        rows.value = e.rows;
        reload({ page: e.page + 1, perPage: e.rows });
    }

    function onSort(e) {
        sortField.value = e.sortField ?? defaultSort;
        sortOrder.value = e.sortOrder || 1;
        reload();
    }

    return { search, rows, first, sortField, sortOrder, reload, onPage, onSort };
}
