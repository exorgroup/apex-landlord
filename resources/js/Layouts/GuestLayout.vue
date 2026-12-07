<script setup>
/** The signed-out shell: a centred card with the product's name (D17 layer 2; replaceable). */
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const brand = computed(() => page.props.landlordBranding ?? {});
</script>

<template>
    <div class="ll-guest">
        <div class="ll-guest__card">
            <div class="ll-guest__brand">
                <img v-if="brand.logo_url" :src="brand.logo_url" alt="" class="ll-guest__logo">
                <span>{{ brand.name }}</span>
            </div>
            <slot />
        </div>
        <ApexAlert />
    </div>
</template>

<style scoped>
.ll-guest { min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; background: var(--bg-app); font-family: var(--font-sans); }
/* A page that needs room (the signup wizard) marks its root `ll-wide`. */
.ll-guest__card:has(.ll-wide) { width: min(54rem, 100%); }
.ll-guest__card { width: min(26rem, 100%); background: var(--bg-surface); border: 1px solid var(--border-subtle); border-radius: var(--r-xl); box-shadow: var(--shadow-md); padding: 2rem; }
.ll-guest__brand { display: flex; align-items: center; gap: 0.6rem; margin-block-end: 1.5rem; font-weight: 650; font-size: var(--t-lg); color: var(--fg-default); }
.ll-guest__logo { width: 2rem; height: 2rem; border-radius: var(--r-md); object-fit: contain; }
</style>
