<script setup>
/** The default Plans & Packages page (D17, layer 3): the host's layout, a heading, the screen. */
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useCan } from '@apex/autentica';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';
import PlansScreen from '../../../Screens/Billing/PlansScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });

const { can } = useCan();
const screen = ref(null);
</script>

<template>
    <Head title="Plans & Packages" />
    <PageHeader title="Plans & Packages" subtitle="What customers subscribe to: prices, features and capacity, kept in step with Stripe.">
        <template #actions>
            <ApexButton v-if="can('landlord_plans', 'update')" label="Sync to Stripe" icon="cloud_upload" variant="outlined" size="sm" @click="screen?.syncStripe()" />
            <ApexButton v-if="can('landlord_plans', 'create')" label="Add plan" icon="add" size="sm" @click="screen?.openCreate()" />
        </template>
    </PageHeader>
    <PlansScreen ref="screen" v-bind="$attrs" />
</template>
