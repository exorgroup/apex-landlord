<script setup>
/**
 * The default Features page (D17, layer 3): the host's layout, a heading, the screen. A host
 * page named `Landlord/Catalog/Features` replaces it; the props arrive from FeatureController
 * and are forwarded whole.
 */
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useCan } from '@apex/autentica';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';
import FeaturesScreen from '../../../Screens/Catalog/FeaturesScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });

const { can } = useCan();
const screen = ref(null);
</script>

<template>
    <Head title="Features" />

    <PageHeader title="Features" subtitle="Capabilities a plan can include: on/off, or a number such as days of retention.">
        <template #actions>
            <ApexButton v-if="can('landlord_catalog', 'create')" label="Add feature" icon="add" size="sm" @click="screen?.openCreate()" />
        </template>
    </PageHeader>

    <FeaturesScreen ref="screen" v-bind="$attrs" />
</template>
