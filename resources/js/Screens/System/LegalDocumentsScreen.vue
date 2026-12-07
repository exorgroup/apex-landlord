<script setup>
/**
 * Legal documents — the four published documents (terms, privacy, acceptable use, DPA). A fixed
 * set, so a plain client-side table: no create or delete. A row opens the full-page editor (a
 * legal text is too long for a modal). "Not published" until a first version is saved.
 */
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { useCan } from '@apex/autentica';

defineProps({
    docs: { type: Array, required: true },   // [{ key, label, title, version, effective_date, published_at, public_path }]
});

const { can } = useCan();
const canUpdate = computed(() => can('landlord_legal', 'update'));

const columns = [
    { field: 'label', header: 'Document', minWidth: '16rem' },
    { field: 'version', header: 'Version', minWidth: '7rem' },
    { field: 'effective_date', header: 'Effective', minWidth: '8rem' },
    { field: 'published_at', header: 'Published', minWidth: '8rem' },
    { field: 'actions', header: '', minWidth: '7rem', frozen: true, alignFrozen: 'right', fixed: true },
];

const edit = (row) => router.visit(route('landlord.legal.edit', row.key));
</script>

<template>
    <div class="ll-card">
        <ApexDataTable
            :value="docs"
            :columns="columns"
            data-key="key"
            grid-lines="horizontal"
            hoverable
            @row-click="(e) => edit(e.data)"
        >
            <template #cell:label="{ row }">
                <span class="ll-who"><b>{{ row.label }}</b><span class="ll-muted ll-small">{{ row.title || 'Not published yet' }}</span></span>
            </template>

            <template #cell:version="{ row }">
                <span v-if="row.version" class="ll-chip" data-tone="info">v{{ row.version }}</span>
                <span v-else class="ll-chip" data-tone="warn">Not published</span>
            </template>

            <template #cell:effective_date="{ row }"><span :class="{ 'll-muted': !row.effective_date }">{{ row.effective_date || '—' }}</span></template>
            <template #cell:published_at="{ row }"><span :class="{ 'll-muted': !row.published_at }">{{ row.published_at || '—' }}</span></template>

            <template #cell:actions="{ row }">
                <span class="ll-actions" @click.stop>
                    <ApexButton
                        v-if="row.version"
                        v-apex-tooltip.top="'Open the public page'"
                        icon="open_in_new"
                        icon-only
                        label="Open the public page"
                        variant="text"
                        size="sm"
                        rounded
                        severity="secondary"
                        :href="row.public_path"
                        target="_blank"
                    />
                    <ApexButton
                        v-apex-tooltip.top="canUpdate ? 'Edit' : 'View'"
                        :icon="canUpdate ? 'edit' : 'visibility'"
                        icon-only
                        :label="canUpdate ? 'Edit' : 'View'"
                        variant="text"
                        size="sm"
                        rounded
                        severity="secondary"
                        @click="edit(row)"
                    />
                </span>
            </template>
        </ApexDataTable>
    </div>
</template>
