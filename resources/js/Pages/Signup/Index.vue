<script setup>
/** The default signup page (D17, layer 3): the guest layout, widened, and the wizard. */
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { guestLayout } from '../../plugin.js';
import SignupScreen from '../../Screens/Signup/SignupScreen.vue';

defineOptions({ layout: guestLayout(), inheritAttrs: false });
const brand = computed(() => usePage().props.landlordBranding?.name ?? '');
</script>

<template>
    <Head :title="brand ? `Create your ${brand} workspace` : 'Create your workspace'" />
    <SignupScreen v-bind="$attrs" />
</template>
