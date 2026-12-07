<script setup>
/** Shown for a landlord page with no screen yet (L4 is built screen by screen): never a blank page. */
import { Head } from '@inertiajs/vue3';
import { landlordLayout } from '../../../plugin.js';
import { missingPage } from '../../../pages.js';
import PageHeader from '../../../Components/PageHeader.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });
</script>

<template>
    <Head title="Not built yet" />
    <PageHeader title="Not built yet" :subtitle="`The ${missingPage} screen hasn’t been built on apex-ui yet.`" />
    <ApexMessage severity="info">The server side works; only this screen is still to come.</ApexMessage>
</template>
