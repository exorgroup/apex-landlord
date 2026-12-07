<script setup>
/** The default Coupons page (D17, layer 3): the host's layout, a heading, the screen. */
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useCan } from '@apex/autentica';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';
import CouponsScreen from '../../../Screens/Billing/CouponsScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });

const { can } = useCan();
const screen = ref(null);
</script>

<template>
    <Head title="Coupons" />

    <PageHeader title="Coupons" subtitle="Discount codes customers enter at checkout, kept in step with Stripe.">
        <template #actions>
            <ApexButton v-if="can('landlord_coupons', 'create')" label="Add coupon" icon="add" size="sm" @click="screen?.openCreate()" />
        </template>
    </PageHeader>

    <CouponsScreen ref="screen" v-bind="$attrs" />
</template>
