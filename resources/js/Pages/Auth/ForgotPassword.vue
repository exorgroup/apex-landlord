<script setup>
/** Operator "forgot password" (default page; the controller names the routes to use). */
import { Head, useForm } from '@inertiajs/vue3';
import { guestLayout } from '../../plugin.js';

defineOptions({ layout: guestLayout() });

const props = defineProps({
    status: { type: String, default: null },
    emailRoute: { type: String, default: 'landlord.password.email' },
    loginRoute: { type: String, default: 'landlord.login' },
});

const form = useForm({ email: '' });
</script>

<template>
    <Head title="Forgot password" />
    <h1 class="ll-auth__title">Forgot your password?</h1>
    <p class="ll-auth__lead">We’ll email you a link to choose a new one.</p>

    <ApexMessage v-if="status" severity="success" class="ll-auth__status">{{ status }}</ApexMessage>

    <form class="ll-auth__form" @submit.prevent="form.post(route(props.emailRoute))">
        <ApexInput v-model="form.email" label="Email" type="email" autocomplete="username" required autofocus :error="form.errors.email" />
        <ApexButton type="submit" label="Email me a reset link" :loading="form.processing" class="ll-auth__submit" />
    </form>

    <a class="ll-auth__link" :href="route(props.loginRoute)">Back to sign in</a>
</template>

<style scoped>
.ll-auth__title { margin: 0; font-size: var(--t-xl); color: var(--fg-default); }
.ll-auth__lead { margin: 0.25rem 0 1.25rem; color: var(--fg-muted); font-size: var(--t-sm); }
.ll-auth__status { margin-block-end: 1rem; }
.ll-auth__form { display: grid; gap: 1rem; }
.ll-auth__submit { width: 100%; }
.ll-auth__link { display: inline-block; margin-block-start: 1rem; font-size: var(--t-sm); color: var(--accent-primary); }
</style>
