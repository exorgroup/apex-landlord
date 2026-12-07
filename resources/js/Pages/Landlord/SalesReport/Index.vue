<script setup>
/** The default Sales report page (D17, layer 3): the host's layout, a heading, the screen. */
import { Head } from '@inertiajs/vue3';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';
import SalesReportScreen from '../../../Screens/Billing/SalesReportScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });
</script>

<template>
    <Head title="Sales report" />
    <PageHeader title="Sales report" subtitle="Sales by VAT treatment for a period, for the VAT and OSS returns." />
    <SalesReportScreen v-bind="$attrs" />
</template>
