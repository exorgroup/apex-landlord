<script setup>
/** The default tenant Billing page (D17, layer 3): the tenant app's layout, a heading, the screen. */
import { Head } from '@inertiajs/vue3';
import { tenantLayout, landlordT as t } from '../../plugin.js';
import PageHeader from '../../Components/PageHeader.vue';
import TenantBillingScreen from '../../Screens/Billing/TenantBillingScreen.vue';

defineOptions({ layout: tenantLayout(), inheritAttrs: false });
</script>

<template>
    <Head :title="t('billing.index.head', 'Billing')" />
    <PageHeader :title="t('billing.index.page_title', 'Billing')" :subtitle="t('billing.index.page_subtitle', 'Your plan, billing details and invoices.')" />
    <TenantBillingScreen v-bind="$attrs" />
</template>
