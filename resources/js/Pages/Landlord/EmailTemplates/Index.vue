<script setup>
/** The default Email templates page (D17, layer 3): the host's layout, a heading, the screen. */
import { Head } from '@inertiajs/vue3';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';
import EmailTemplatesScreen from '../../../Screens/System/EmailTemplatesScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });
</script>

<template>
    <Head title="Email templates" />
    <PageHeader title="Email templates" subtitle="The wording of the emails the platform sends to tenants and operators." />
    <EmailTemplatesScreen v-bind="$attrs" />
</template>
