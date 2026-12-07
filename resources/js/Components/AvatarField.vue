<script setup>
/**
 * A person's photo as a round avatar: the stored photo, the picked one, or their initials, with a
 * camera button to choose a new one (cropped square before it is uploaded) and Remove for a
 * stored one. Like ApexImageField it never uploads: `v-model` is the cropped File, and
 * `v-model:removed` the instruction to clear what is stored (empty means keep on the server).
 */
import { computed, ref, watch, onBeforeUnmount } from 'vue';

const props = defineProps({
    modelValue: { type: Object, default: null },        // File | null
    removed: { type: Boolean, default: false },
    previewUrl: { type: String, default: null },       // what is stored now
    name: { type: String, default: '' },               // for the initials
    disabled: { type: Boolean, default: false },
    maxKb: { type: Number, default: 4096 },
    error: { type: String, default: null },
    uploadLabel: { type: String, default: 'Upload' },
    removeLabel: { type: String, default: 'Remove' },
});
const emit = defineEmits(['update:modelValue', 'update:removed']);

const input = ref(null);
const cropper = ref(null);
const pending = ref(null);
const open = ref(false);
const busy = ref(false);
const problem = ref(null);

const pickedUrl = ref(null);
watch(() => props.modelValue, (file) => {
    if (pickedUrl.value) URL.revokeObjectURL(pickedUrl.value);
    pickedUrl.value = file ? URL.createObjectURL(file) : null;
}, { immediate: true });
onBeforeUnmount(() => pickedUrl.value && URL.revokeObjectURL(pickedUrl.value));

const shown = computed(() => pickedUrl.value || (props.removed ? null : props.previewUrl));
const initials = computed(() => props.name.trim().split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join(''));

function choose() {
    if (!props.disabled) input.value?.click();
}

function onPick(e) {
    const file = e.target.files?.[0];
    e.target.value = '';   // so picking the same file again still fires
    problem.value = null;
    if (!file) return;
    if (!file.type.startsWith('image/')) { problem.value = 'That file is not an image.'; return; }
    pending.value = file;
    open.value = true;
}

async function useCrop() {
    if (!cropper.value || !pending.value) return;
    busy.value = true;
    try {
        const { blob } = await cropper.value.render();
        if (blob.size > props.maxKb * 1024) {
            problem.value = `The photo is larger than ${Math.round(props.maxKb / 1024)} MB.`;
            return;
        }
        const stem = pending.value.name.replace(/\.[^.]+$/, '') || 'photo';
        emit('update:modelValue', new File([blob], `${stem}.webp`, { type: blob.type }));
        if (props.removed) emit('update:removed', false);
        open.value = false;
        pending.value = null;
    } catch (err) {
        problem.value = err instanceof Error ? err.message : 'The photo could not be prepared.';
    } finally {
        busy.value = false;
    }
}

function cancelCrop() {
    open.value = false;
    pending.value = null;
}

function remove() {
    emit('update:modelValue', null);
    emit('update:removed', true);
}
</script>

<template>
    <div class="ll-avf">
        <input ref="input" type="file" accept="image/*" class="ll-avf__input" @change="onPick" />
        <button type="button" class="ll-avf__face" :disabled="disabled" :aria-label="uploadLabel" @click="choose">
            <img v-if="shown" :src="shown" alt="" class="ll-avf__img" />
            <span v-else class="ll-avf__initials">{{ initials || '?' }}</span>
            <span v-if="!disabled" class="ll-avf__cam"><ApexIcon name="photo_camera" :size="16" /></span>
        </button>
        <span v-if="!disabled" class="ll-avf__links">
            <button type="button" class="ll-avf__link" @click="choose">{{ uploadLabel }}</button>
            <button v-if="shown" type="button" class="ll-avf__link" data-tone="danger" @click="remove">{{ removeLabel }}</button>
        </span>
        <small v-if="problem || error" class="ll-avf__error">{{ problem || error }}</small>

        <ApexDialog v-model:visible="open" eyebrow="Photo" header="Crop Photo" subtitle="Drag the square over the part to keep." icon="crop" modal width="min(640px, 94vw)" @hide="cancelCrop">
            <ApexImageCrop ref="cropper" :src="pending" :target="{ width: 256, height: 256 }" lock-ratio />
            <template #footer>
                <ApexButton variant="text" severity="secondary" size="sm" @click="cancelCrop">Cancel</ApexButton>
                <ApexButton size="sm" icon="check" :disabled="busy" @click="useCrop">Use this photo</ApexButton>
            </template>
        </ApexDialog>
    </div>
</template>

<style scoped>
.ll-avf { display: flex; flex-direction: column; align-items: center; gap: 0.5rem; }
.ll-avf__input { display: none; }
.ll-avf__face {
    position: relative; inline-size: 128px; block-size: 128px; border-radius: 50%; border: 0; padding: 0;
    background: var(--accent-primary); color: #fff; cursor: pointer; overflow: visible;
}
.ll-avf__face:disabled { cursor: default; }
.ll-avf__img { inline-size: 100%; block-size: 100%; border-radius: 50%; object-fit: cover; display: block; }
.ll-avf__initials { font-size: 2.6rem; font-weight: 700; letter-spacing: 0.02em; }
.ll-avf__cam {
    position: absolute; inset-inline-end: 4px; inset-block-end: 6px; inline-size: 34px; block-size: 34px;
    display: grid; place-items: center; border-radius: 50%; background: var(--surface-0, #fff);
    color: var(--accent-primary); box-shadow: 0 1px 4px rgb(0 0 0 / 0.2);
}
.ll-avf__links { display: flex; gap: 0.75rem; }
.ll-avf__link { border: 0; background: none; padding: 0; font-weight: 600; font-size: var(--t-sm); color: var(--text-primary, inherit); cursor: pointer; }
.ll-avf__link[data-tone='danger'] { color: var(--danger, #c0392b); }
.ll-avf__error { color: var(--danger, #c0392b); font-size: var(--t-xs); text-align: center; }
</style>
