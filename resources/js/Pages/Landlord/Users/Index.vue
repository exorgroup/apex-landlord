<script setup>
/** The default Operators page (D17, layer 3): the host's layout, a heading, the screen. */
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useCan } from '@apex/autentica';
import { landlordLayout } from '../../../plugin.js';
import PageHeader from '../../../Components/PageHeader.vue';
import OperatorsScreen from '../../../Screens/Administration/OperatorsScreen.vue';

defineOptions({ layout: landlordLayout(), inheritAttrs: false });

const { can } = useCan();
const screen = ref(null);
</script>

<template>
    <Head title="Operators" />
    <PageHeader title="Operators" subtitle="The people who run this console. What they may do comes from their groups.">
        <template #actions>
            <ApexButton v-if="can('landlord_operators', 'create')" label="Add operator" icon="add" size="sm" @click="screen?.openCreate()" />
        </template>
    </PageHeader>
    <OperatorsScreen ref="screen" v-bind="$attrs" />
</template>
