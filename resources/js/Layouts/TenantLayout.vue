<script setup>
/**
 * The tenant-side default shell (the Billing page): a bare, centred page with the alert. A host
 * passes its own signed-in layout as `tenantLayout` (LandlordPlugin), so Billing sits in the app's
 * own menu; this is only what shows when it does not.
 */
</script>

<template>
    <div class="ll-tenant">
        <main class="ll-tenant__main"><slot /></main>
        <ApexAlert />
    </div>
</template>

<style scoped>
.ll-tenant { min-height: 100vh; background: var(--bg-app); font-family: var(--font-sans); }
.ll-tenant__main { max-width: 72rem; margin: 0 auto; padding: 2rem 1.5rem; }
</style>
