import { usePage } from '@inertiajs/vue3';
import { setAlertInterpreter } from '@exorgroup/apex-ui';
import LandlordLayout from './Layouts/LandlordLayout.vue';
import GuestLayout from './Layouts/GuestLayout.vue';
import TenantLayout from './Layouts/TenantLayout.vue';
import './styles/screens.css';   // the screens' shared look (apex-ui tokens only)

/*
 * The landlord screens' host-wide settings (D17). A host installs it once:
 *
 *     app.use(LandlordPlugin, { layout: MyAdminLayout, guestLayout: MyGuestLayout })   // both optional (layer 2)
 *
 * In the TENANT app (the Billing page) pass `tenantLayout`: the app's own signed-in layout, since
 * the package's default is a bare page. `t(key, default, replace)` rewords the customer-facing
 * texts (Pando: its per-tenant string overrides); the default fills `:placeholders` in.
 *
 * `alertInterpreter: false` when the host already registers its own (TBX does).
 */
const fill = (text, replace = {}) => Object.entries(replace).reduce((s, [k, v]) => s.replaceAll(`:${k}`, String(v)), text);
const options = { layout: LandlordLayout, guestLayout: GuestLayout, tenantLayout: TenantLayout, t: (key, text, replace) => fill(text, replace) };

/**
 * How every overlay (the form modal, the alert, a dialog) moves: it flies in from the top and
 * settles in the centre, and leaves from the centre down and out. Pass it to ApexUI
 * (`overlayTransition`); needs animate.css. A host may pass its own instead.
 */
export const landlordOverlayTransition = {
    enterClass: 'animate__animated animate__fadeInDownBig',
    leaveClass: 'animate__animated animate__fadeOutDownBig',
    enterDuration: '550ms',
    leaveDuration: '400ms',
};

/** The layout every default landlord page uses: the package's, or the host's. */
export const landlordLayout = () => options.layout;

/** The signed-out pages' layout (sign in, password reset, signup). */
export const guestLayout = () => options.guestLayout;

/** The tenant app's layout, for the Billing page: the host's (`tenantLayout`), or a bare page. */
export const tenantLayout = () => options.tenantLayout;

/** A customer-facing text, through the host's `t` when it gave one. */
export const landlordT = (key, text, replace = {}) => options.t(key, text, replace);

/**
 * A refusal is not a success. A controller that refuses with `back()->with('error', …)`
 * returns a 302, so Inertia reports success and only the flash knows better: downgrade the
 * alert's outcome and show the server's own words (useRecordActions relies on this).
 */
export function landlordAlertInterpreter(raw) {
    const said = raw && typeof raw === 'object' ? raw : {};
    const flash = usePage().props?.flash ?? {};

    if (flash.error) {
        return { ...said, ok: false, title: undefined, message: flash.error };
    }

    return { ...said, ok: said.ok !== false };
}

export const LandlordPlugin = {
    install(app, config = {}) {
        if (config.layout) options.layout = config.layout;
        if (config.guestLayout) options.guestLayout = config.guestLayout;
        if (config.tenantLayout) options.tenantLayout = config.tenantLayout;
        if (config.t) options.t = config.t;
        if (config.alertInterpreter !== false) setAlertInterpreter(landlordAlertInterpreter);
    },
};
