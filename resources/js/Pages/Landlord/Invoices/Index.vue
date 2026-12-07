<script setup>
/** The default Invoices page (D17, layer 3): the host's layout, a heading, the screen. */
import { Head } from '@inertiajs/vue3';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';
import InvoicesScreen from '../../../Screens/Billing/InvoicesScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });
</script>

<template>
    <Head title="Invoices" />
    <PageHeader title="Invoices" subtitle="Finalised invoices across all tenants, straight from Stripe." />
    <InvoicesScreen v-bind="$attrs" />
</template>
