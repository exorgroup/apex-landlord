<script setup>
/** Operator "choose a new password" from the emailed link (default page). */
import { Head, useForm } from '@inertiajs/vue3';
import { guestLayout } from '../../plugin.js';

defineOptions({ layout: guestLayout() });

const props = defineProps({
    email: { type: String, default: '' },
    token: { type: String, required: true },
    storeRoute: { type: String, default: 'landlord.password.store' },
});

const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });

function submit() {
    form.post(route(props.storeRoute), { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <Head title="Choose a new password" />
    <h1 class="ll-auth__title">Choose a new password</h1>

    <form class="ll-auth__form" @submit.prevent="submit">
        <ApexInput v-model="form.email" label="Email" type="email" autocomplete="username" required :error="form.errors.email" />
        <ApexPassword v-model="form.password" label="New password" autocomplete="new-password" required :error="form.errors.password" />
        <ApexPassword v-model="form.password_confirmation" label="Confirm password" autocomplete="new-password" :meter="false" :checklist="false" required :error="form.errors.password_confirmation" />
        <ApexButton type="submit" label="Save password" :loading="form.processing" class="ll-auth__submit" />
    </form>
</template>

<style scoped>
.ll-auth__title { margin: 0 0 1.25rem; font-size: var(--t-xl); color: var(--fg-default); }
.ll-auth__form { display: grid; gap: 1rem; }
.ll-auth__submit { width: 100%; }
</style>
