<script setup>
/** The default Resources page (D17, layer 3): the host's layout, a heading, the screen. */
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useCan } from '@apex/autentica';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';
import ResourcesScreen from '../../../Screens/Catalog/ResourcesScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });

const { can } = useCan();
const screen = ref(null);
</script>

<template>
    <Head title="Resources" />
    <PageHeader title="Resources" subtitle="Capacities plans include and customers can buy more of, priced per plan in tiers.">
        <template #actions>
            <ApexButton v-if="can('landlord_catalog', 'create')" label="Add resource" icon="add" size="sm" @click="screen?.openCreate()" />
        </template>
    </PageHeader>
    <ResourcesScreen ref="screen" v-bind="$attrs" />
</template>
