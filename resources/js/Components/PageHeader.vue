<script setup>
/** A page's title band: heading, subtitle, actions on the right (the host may use its own). */
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
});
</script>

<template>
    <header class="ll-page-header">
        <div>
            <h1 class="ll-page-header__title">{{ title }}</h1>
            <p v-if="subtitle" class="ll-page-header__subtitle">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.actions" class="ll-page-header__actions"><slot name="actions" /></div>
    </header>
</template>

<style scoped>
.ll-page-header { display: flex; align-items: flex-end; justify-content: space-between; gap: 1rem; margin-block-end: 1.25rem; }
.ll-page-header__title { margin: 0; font-size: var(--t-2xl); font-weight: 650; color: var(--fg-default); }
.ll-page-header__subtitle { margin: 0.25rem 0 0; color: var(--fg-muted); }
.ll-page-header__actions { display: flex; gap: 0.5rem; }
</style>
