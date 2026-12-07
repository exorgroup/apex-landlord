<script setup>
/**
 * The default tenant page (D17, layer 3): a way back, then the detail. A host that wants to draw
 * its own tab (`landlord.tenant.tabs`) wraps TenantDetail in its own page and fills `#tab-<key>`.
 */
import { Head, Link } from '@inertiajs/vue3';
import { landlordLayout } from '../../../plugin.js';
import TenantDetail from '../../../Screens/Tenants/TenantDetail.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });
defineProps({ tenant: { type: Object, required: true } });
</script>

<template>
    <Head :title="tenant.company || tenant.id" />
    <Link :href="route('landlord.tenants.index')" class="ll-back"><ApexIcon name="arrow_back" :size="16" /> All tenants</Link>
    <TenantDetail :tenant="tenant" v-bind="$attrs" />
</template>

<style scoped>
.ll-back { display: inline-flex; align-items: center; gap: 0.3rem; margin-block-end: 1rem; color: var(--fg-muted); font-size: var(--t-sm); text-decoration: none; }
.ll-back:hover { color: var(--fg-default); }
</style>
