<script setup>
/**
 * An HTML document field WITH its formatting toolbar. apex-ui's ApexHTMLEditor draws no toolbar
 * of its own (its `toolbar` slot is the host's), so a bare `type: 'html'` field is a page you
 * can only type into. Used through ApexForm's `field-<key>` slot:
 *
 *     <template #field-body="{ field, value, error, update, blur }">
 *         <HtmlField :field="field" :value="value" :error="error" @update="update" @blur="blur" />
 *     </template>
 *
 * The toolbar is apex-ui's standard set (block type, bold/italic/underline/strike, link, highlight,
 * image, table, lists, alignment, undo/redo, source), less the code marks a legal text or an email
 * does not use. Images go in by URL (or inline when uploaded: there is no media store here).
 */
const props = defineProps({
    field: { type: Object, required: true },   // the ApexForm field: label, required, help, readonly, props
    value: { type: String, default: '' },
    error: { type: String, default: null },
});
const emit = defineEmits(['update', 'blur']);

const EXCLUDE = ['code', 'code_block', 'task_list', 'cut', 'copy', 'paste'];
</script>

<template>
    <ApexHTMLEditor
        v-bind="field.props"
        :html="value ?? ''"
        :label="field.label"
        :required="field.required"
        :help="field.help"
        :error="error"
        :readonly="field.readonly"
        @update:html="(v) => emit('update', v)"
        @blur="emit('blur')"
    >
        <template v-if="!field.readonly" #toolbar="t">
            <ApexEditorToolbar :active="t.active" :can="t.commands" :run="t.run" :exclude="EXCLUDE" sticky>
                <template #link>
                    <ApexEditorLink
                        :active="t.active"
                        :href="t.linkContext().href"
                        :target="t.linkContext().target"
                        :open-request="t.linkRequest"
                        @apply="(p) => t.setLink(p)"
                        @remove="t.unsetLink()"
                    />
                </template>
                <template #table>
                    <ApexEditorTableGrid :open-request="t.tableRequest" :insert="t.insertTable" />
                </template>
            </ApexEditorToolbar>
            <ApexEditorImage :open-request="t.imageRequest" :attrs="t.imageAttrs" @apply="t.applyImage" />
        </template>
    </ApexHTMLEditor>
</template>
