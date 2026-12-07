<script setup>
/** Operator sign-in (default page; a host page `Landlord/Auth/Login` replaces it). */
import { Head, useForm } from '@inertiajs/vue3';
import { guestLayout } from '../../../plugin.js';

defineOptions({ layout: guestLayout() });

const form = useForm({ email: '', password: '', remember: false });

function submit() {
    form.post(route('landlord.login'), { onFinish: () => form.reset('password') });
}
</script>

<template>
    <Head title="Sign in" />
    <h1 class="ll-auth__title">Sign in</h1>
    <p class="ll-auth__lead">The landlord console, for operators.</p>

    <form class="ll-auth__form" @submit.prevent="submit">
        <ApexInput v-model="form.email" label="Email" type="email" autocomplete="username" required autofocus :error="form.errors.email" />
        <ApexPassword v-model="form.password" label="Password" autocomplete="current-password" :meter="false" :checklist="false" required :error="form.errors.password" />
        <ApexCheckbox v-model="form.remember" label="Keep me signed in" />
        <ApexButton type="submit" label="Sign in" :loading="form.processing" class="ll-auth__submit" />
    </form>

    <a class="ll-auth__link" :href="route('landlord.password.request')">Forgot your password?</a>
</template>

<style scoped>
.ll-auth__title { margin: 0; font-size: var(--t-xl); color: var(--fg-default); }
.ll-auth__lead { margin: 0.25rem 0 1.25rem; color: var(--fg-muted); font-size: var(--t-sm); }
.ll-auth__form { display: grid; gap: 1rem; }
.ll-auth__submit { width: 100%; }
.ll-auth__link { display: inline-block; margin-block-start: 1rem; font-size: var(--t-sm); color: var(--accent-primary); }
</style>
