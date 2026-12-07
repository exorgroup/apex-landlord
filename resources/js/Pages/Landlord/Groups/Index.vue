<script setup>
/**
 * Groups & permissions — apex-autentica-ui's screen in the console (D13). The screen, its routes
 * (`admin.roles.*`, behind `landlord.gate`) and its rules are autentica-ui's; this page gives it
 * the landlord layout and heading (`autentica-ui.pages.roles` points here).
 */
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useCan } from '@apex/autentica';
import { RolesScreen } from '@apex/autentica-ui';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });

const { can } = useCan();
const screen = ref(null);
</script>

<template>
    <Head title="Groups & permissions" />
    <PageHeader title="Groups & permissions" subtitle="What each group of operators may do in the console.">
        <template #actions>
            <ApexButton v-if="can('groups', 'create')" label="Add group" icon="add" size="sm" @click="screen?.openCreate()" />
        </template>
    </PageHeader>
    <RolesScreen ref="screen" v-bind="$attrs" :dialog_head="{ eyebrow: 'Group', icon: 'group', titles: { create: 'Add Group', rename: 'Rename Group' } }" />
</template>
