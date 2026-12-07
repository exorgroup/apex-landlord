import { ref } from 'vue';

/*
 * Page resolution (D17, layer 3): the HOST's page of the same name wins, then the package's
 * default. A host passes its own glob:
 *
 *     resolve: (name) => resolveLandlordPage(name, import.meta.glob('./Pages/**\/*.vue'))
 *
 * and can resolve its non-landlord pages through the same call. A name neither has gets the
 * "not built yet" placeholder, never a blank page.
 */
export const landlordPages = import.meta.glob('./Pages/**/*.vue');

/** The page name the placeholder is standing in for. */
export const missingPage = ref('');

function find(glob, name) {
    const suffix = `/Pages/${name}.vue`;
    const key = Object.keys(glob).find((k) => k.endsWith(suffix));

    return key ? glob[key] : null;
}

export async function resolveLandlordPage(name, hostPages = {}) {
    let loader = find(hostPages, name) ?? find(landlordPages, name);
    if (!loader) {
        console.warn(`apex-landlord: no page "${name}" yet; showing the placeholder.`);
        missingPage.value = name;
        loader = landlordPages['./Pages/Landlord/_/NotBuiltYet.vue'];
    }
    const module = typeof loader === 'function' ? await loader() : loader;

    return module.default ?? module;
}
