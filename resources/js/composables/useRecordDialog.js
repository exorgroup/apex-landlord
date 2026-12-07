import { computed, ref } from 'vue';
import { useApexAlert } from '@exorgroup/apex-ui';
import { markRequired } from './requiredMarks.js';

/**
 * One ApexForm modal for create, edit and view (read-only without update permission), with
 * "discard changes?" on closing a changed form. The screen keeps its own form and schema.
 *
 *     const dialog = useRecordDialog({ form, blank: BLANK, canUpdate, noun: 'feature', toForm: (row) => ({…}) });
 *     <ApexForm v-model:open="dialog.dialogOpen.value" … @cancel="dialog.requestClose" />
 *
 * @param {object} o
 * @param {object|(() => object)} o.form  a (Precognition) Inertia form, or a getter for one (the
 *                               form's url usually needs this dialog's `editing`, so it is made after)
 * @param {object} o.blank       the empty record
 * @param {import('vue').Ref<boolean>} o.canUpdate
 * @param {string} o.noun        for the discard question ("this feature")
 * @param {(row: object) => object} [o.toForm]  a row → the form's values (units, casts)
 */
export function useRecordDialog({ form: formOrGetter, blank, canUpdate, noun, toForm }) {
    const { confirm } = useApexAlert();
    const theForm = () => (typeof formOrGetter === 'function' ? formOrGetter() : formOrGetter);
    const open = ref(false);
    const editing = ref(null);
    const viewing = computed(() => editing.value !== null && !canUpdate.value);

    function fill(row) {
        const values = toForm ? toForm(row) : row;
        const form = theForm();
        form.defaults(Object.fromEntries(Object.keys(blank).map((k) => [k, values[k] ?? blank[k]])));
        form.reset();
        form.clearErrors();
    }

    function openCreate() {
        editing.value = null;
        fill(blank);
        open.value = true;
    }

    function openRow(row) {
        editing.value = row;
        fill(row);
        open.value = true;
    }

    async function requestClose() {
        if (!viewing.value && theForm().isDirty) {
            const ok = await confirm({
                tone: 'warn',
                title: 'Discard changes?',
                message: `What you changed in this ${noun} has not been saved.`,
                confirmText: 'Discard',
                cancelText: 'Keep editing',
            });
            if (!ok) return;
        }
        open.value = false;
    }

    const dialogOpen = computed({
        get: () => open.value,
        set: (v) => { if (v) open.value = true; else requestClose(); },
    });

    /** A field as the dialog shows it: marked required (the asterisk) when its server rules say so; read-only while viewing. */
    const field = (f) => (viewing.value ? { ...f, required: false, readonly: true } : markRequired(f));

    return { open, editing, viewing, openCreate, openRow, requestClose, dialogOpen, field, close: () => { open.value = false; } };
}
