/*
 * The workbench host (D18): set up exactly as a host app sets up the landlord screens.
 * Tokens FIRST (apex-ui's styles are written against them), then the components.
 */
import '@exorgroup/apex-ui/tokens.css';
import '@exorgroup/apex-ui/style.css';
import 'animate.css';

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { ApexUI } from '@exorgroup/apex-ui';
import { ZiggyVue } from 'ziggy-js';
import { useCan } from '@apex/autentica';
import { LandlordPlugin, landlordOverlayTransition, resolveLandlordPage } from '@apex/landlord';

createInertiaApp({
    title: (title) => (title ? `${title} · ` : '') + 'Landlord Workbench',
    // The host's own pages first (none here), then the package's defaults (D17, layer 3).
    resolve: (name) => resolveLandlordPage(name, import.meta.glob('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        // apex-ui hides what the operator may not do, from apex-autentica's permission map.
        const { can } = useCan();
        const app = createApp({ render: () => h(App, props) });
        app.use(plugin)
            .use(ZiggyVue)
            .use(ApexUI, {
                can: (action, resource) => can(resource, action),
                labelPlacement: 'top',   // labels above the fields (as APEX Pando); a host's choice
                ripple: true,
                // In from the top to the centre, out from the centre downwards (modal and alert alike).
                overlayTransition: landlordOverlayTransition,
            })
            .use(LandlordPlugin);

        return app.mount(el);
    },
});
