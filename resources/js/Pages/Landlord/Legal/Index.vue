<script setup>
/** The default Legal documents page (D17, layer 3). */
import { Head } from '@inertiajs/vue3';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';
import LegalDocumentsScreen from '../../../Screens/System/LegalDocumentsScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });
</script>

<template>
    <Head title="Legal documents" />
    <PageHeader title="Legal documents" subtitle="The terms customers accept at signup and the policies the public pages show." />
    <LegalDocumentsScreen v-bind="$attrs" />
</template>
