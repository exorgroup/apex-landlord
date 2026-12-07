<script setup>
/** The default Tenants page (D17, layer 3): the host's layout, a heading, the screen. */
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useCan } from '@apex/autentica';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';
import TenantsScreen from '../../../Screens/Tenants/TenantsScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });

const { can } = useCan();
const screen = ref(null);
</script>

<template>
    <Head title="Tenants" />
    <PageHeader title="Tenants" subtitle="Every workspace, its plan and what it uses now (read live from its database).">
        <template #actions>
            <ApexButton v-if="can('landlord_tenants', 'create')" label="Add tenant" icon="add" size="sm" @click="screen?.openCreate()" />
        </template>
    </PageHeader>
    <TenantsScreen ref="screen" v-bind="$attrs" />
</template>
