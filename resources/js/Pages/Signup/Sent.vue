<script setup>
/** After signing up: check your email (default page). Nothing exists until the link is opened. */
import { Head, Link } from '@inertiajs/vue3';
import { guestLayout } from '../../plugin.js';

defineOptions({ layout: guestLayout() });
defineProps({ email: { type: String, default: null } });
</script>

<template>
    <Head title="Check your email" />
    <div class="ll-sent">
        <span class="ll-sent__icon"><ApexIcon name="mark_email_unread" :size="28" /></span>
        <h1 class="ll-sent__title">Check your email</h1>
        <p class="ll-sent__text">
            We sent a link to <b v-if="email">{{ email }}</b><template v-else>your address</template>.
            Open it to confirm your email and create your workspace. It is valid for 24 hours.
        </p>
        <p class="ll-muted ll-small">Nothing there? Check your spam folder, or <Link :href="route('signup')">sign up again</Link>.</p>
    </div>
</template>

<style scoped>
.ll-sent { display: grid; justify-items: center; gap: 0.75rem; text-align: center; }
.ll-sent__icon { display: grid; place-items: center; width: 3.5rem; height: 3.5rem; border-radius: var(--r-full); background: color-mix(in oklch, var(--accent-primary) 12%, transparent); color: var(--accent-primary); }
.ll-sent__title { margin: 0; font-size: var(--t-xl); color: var(--fg-default); }
.ll-sent__text { margin: 0; color: var(--fg-default); line-height: 1.5; }
.ll-sent p { margin: 0; }
</style>
