<script setup>
/** The default Subscriptions page (D17, layer 3): the host's layout, a heading, the screen. */
import { Head } from '@inertiajs/vue3';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';
import SubscriptionsScreen from '../../../Screens/Billing/SubscriptionsScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });
</script>

<template>
    <Head title="Subscriptions" />
    <PageHeader title="Subscriptions" subtitle="Every tenant’s subscription. Open one to manage it on the tenant." />
    <SubscriptionsScreen v-bind="$attrs" />
</template>
