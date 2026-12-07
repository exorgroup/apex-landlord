<script setup>
/** The default Dashboard page (D17, layer 3): the host's layout, a greeting, the screen. */
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { landlordLayout } from '../../plugin.js';
import PageHeader from '../../Components/PageHeader.vue';
import DashboardScreen from '../../Screens/Dashboard/DashboardScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });

const page = usePage();
const firstName = computed(() => (page.props.auth?.user?.name ?? '').split(' ')[0]);
const greeting = computed(() => {
    const h = new Date().getHours();
    return h < 12 ? 'Good morning' : (h < 18 ? 'Good afternoon' : 'Good evening');
});
</script>

<template>
    <Head title="Dashboard" />
    <PageHeader :title="firstName ? `${greeting}, ${firstName}.` : 'Dashboard'" subtitle="How the platform is doing." />
    <DashboardScreen v-bind="$attrs" />
</template>
