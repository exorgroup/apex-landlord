<script setup>
/** The default Settings page (D17, layer 3): the host's layout, a heading, the screen. */
import { Head } from '@inertiajs/vue3';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';
import SettingsScreen from '../../../Screens/System/SettingsScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });
</script>

<template>
    <Head title="Settings" />
    <PageHeader title="Settings" subtitle="Platform-wide settings, and the baseline your app sets for its tenants." />
    <SettingsScreen v-bind="$attrs" />
</template>
