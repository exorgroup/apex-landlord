import { router } from '@inertiajs/vue3';
import { useRecordActions } from '@apex/autentica-ui/composables/useRecordActions.js';

/**
 * A one-click server action (block, send an email, suspend…) as ONE apex-ui alert: ask →
 * working → the server's answer. useRecordActions does this for save and delete; this is the
 * same for any other visit (POST by default; `method` for PUT / PATCH / DELETE). A refusal comes back as an error flash, which the alert interpreter
 * reports in the server's own words.
 *
 *     const post = usePostAction();
 *     post(route('landlord.users.block', id), { confirm: {…}, workingTitle: 'Blocking…', doneTitle: 'Blocked' });
 */
export function usePostAction() {
    const { run, working, REPORT } = useRecordActions();

    return (url, { confirm, data = {}, method = 'post', onSuccess, workingTitle = 'Working…', doneTitle = 'Done', refusedTitle = 'Not done' } = {}) => run({
        confirm,
        progress: working(workingTitle),
        action: () => new Promise((resolve) => {
            let accepted = false;
            let invalid = null;   // a validation failure: the server's first message, said in the alert
            const options = {
                preserveScroll: true,
                onSuccess: (page) => { accepted = true; onSuccess?.(page); },
                onError: (errors) => { invalid = Object.values(errors ?? {})[0] ?? null; },
                onFinish: () => resolve(accepted ? { ok: true, title: doneTitle } : { ok: false, title: refusedTitle, ...(invalid ? { message: invalid } : {}) }),
            };
            /* Inertia's delete takes its body as `data` in the options; the others take it second. */
            if (method === 'delete') router.delete(url, { ...options, data });
            else router[method](url, data, options);
        }),
        result: { ...REPORT, title: refusedTitle },
    });
}
