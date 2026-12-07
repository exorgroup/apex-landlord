<script setup>
/** The default legal document editor page (D17, layer 3): a back link, the editor. */
import { Head, Link } from '@inertiajs/vue3';
import { landlordLayout } from '../../../plugin.js';
import LegalDocumentEditor from '../../../Screens/System/LegalDocumentEditor.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });
defineProps({ doc: { type: Object, required: true } });
</script>

<template>
    <Head :title="doc.label" />
    <Link :href="route('landlord.legal.index')" class="ll-back"><ApexIcon name="arrow_back" :size="16" /> Legal documents</Link>
    <LegalDocumentEditor :doc="doc" v-bind="$attrs" />
</template>

<style scoped>
.ll-back { display: inline-flex; align-items: center; gap: 0.3rem; margin-block-end: 1rem; color: var(--fg-muted); font-size: var(--t-sm); text-decoration: none; }
.ll-back:hover { color: var(--fg-default); }
</style>
