<script setup>
/**
 * The default landlord console shell (D17, layer 2): apex-ui's sidebar layout, the console
 * menu the server shares (`landlordNav`: already filtered to what this operator may read),
 * the branding, and the alert every save/delete reports through. A host replaces it with
 * `app.use(LandlordPlugin, { layout })`; its colours come from the apex-ui tokens (layer 1).
 */
import { computed, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useApexAlert } from '@exorgroup/apex-ui';

const page = usePage();
const { notify, state: alertState } = useApexAlert();

const brand = computed(() => page.props.landlordBranding ?? {});
const user = computed(() => page.props.auth?.user ?? null);
const here = computed(() => page.url.split('?')[0]);

/* landlordNav → ApexMenu: a named section is a top-level group (ApexMenu draws those as an
   always-open section label); the unnamed section's items sit at the top. */
const row = (item) => ({
    key: item.key,
    label: item.label,
    icon: item.icon,
    href: item.href,
    active: new URL(item.href, window.location.origin).pathname === here.value,
});
const menu = computed(() => (page.props.landlordNav ?? []).flatMap((section) => (section.section
    ? [{ key: `section:${section.section}`, label: section.section, items: section.items.map(row) }]
    : section.items.map(row))));

function go(event) {
    const href = event?.item?.href;
    if (href) {
        event.originalEvent?.preventDefault?.();
        router.visit(href);
    }
}

/* A flash with no alert already open for it (e.g. after a toggle's plain post) is still shown.
   While an alert IS open, its action owns the report (useRecordActions + the interpreter): one
   action, one message. */
watch(() => page.props.flash, (flash) => {
    if (alertState.open) return;
    if (flash?.success) notify({ tone: 'success', title: flash.success, autoClose: 3000 });
    else if (flash?.error) notify({ tone: 'danger', title: 'Not done', message: flash.error });
}, { deep: true });
</script>

<template>
    <ApexSidebarLayout class="ll-shell">
        <ApexSidebar id="primary" collapsible="icon">
            <template #header="{ collapsed }">
                <div class="ll-brand">
                    <img v-if="brand.logo_url" :src="brand.logo_url" alt="" class="ll-brand__logo">
                    <span v-if="!collapsed" class="ll-brand__name">{{ brand.name }}</span>
                </div>
            </template>

            <ApexMenu :items="menu" label-caps @item-click="go" />

            <template #footer="{ collapsed }">
                <div class="ll-user">
                    <ApexIcon name="account_circle" />
                    <span v-if="!collapsed" class="ll-user__name">{{ user?.name }}</span>
                    <ApexButton
                        v-if="!collapsed"
                        icon="logout"
                        icon-only
                        label="Sign out"
                        variant="text"
                        size="sm"
                        @click="router.post(route('landlord.logout'))"
                    />
                </div>
            </template>
        </ApexSidebar>

        <ApexSidebarInset scroll>
            <div class="ll-topbar"><ApexSidebarTrigger /></div>
            <main class="ll-main"><slot /></main>
        </ApexSidebarInset>

        <ApexAlert />
    </ApexSidebarLayout>
</template>

<style scoped>
.ll-shell { min-height: 100vh; background: var(--bg-app); font-family: var(--font-sans); }
.ll-brand { display: flex; align-items: center; gap: 0.6rem; padding: 0.9rem 0.75rem; }
.ll-brand__logo { width: 2rem; height: 2rem; border-radius: var(--r-md); object-fit: contain; }
.ll-brand__name { font-weight: 650; font-size: var(--t-md); color: var(--fg-default); }
.ll-user { display: flex; align-items: center; gap: 0.5rem; padding: 0.75rem; color: var(--fg-muted); }
.ll-user__name { flex: 1; font-size: var(--t-sm); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ll-topbar { display: flex; align-items: center; padding: 0.5rem 1rem; border-block-end: 1px solid var(--border-subtle); background: var(--bg-surface); }
.ll-main { padding: 1.5rem 2rem; max-width: 90rem; }
</style>
