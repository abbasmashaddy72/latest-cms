<script setup>
import { ref, nextTick } from 'vue';
import { useText } from '../../../composables/website.js';
const t = useText();
const dialog = ref(null);
const picture = ref(null);
let trigger;
async function open(image, event) {
    picture.value = image;
    trigger = event.currentTarget;
    await nextTick();
    dialog.value?.showModal();
}
function close() {
    dialog.value?.close();
}
function restoreFocus() {
    picture.value = null;
    trigger?.focus();
}
</script>

<template>
    <slot :open="open"></slot>
    <dialog
        ref="dialog"
        class="fixed max-h-[95dvh] w-[min(96vw,80rem)] max-w-none rounded-2xl bg-slate-950 p-4 text-white backdrop:bg-slate-950/90"
        :aria-label="t('image_preview')"
        @close="restoreFocus"
        @click="(event) => event.target === dialog && close()">
        <div class="mb-3 flex justify-end">
            <button
                type="button"
                class="button-secondary !border-white/40 !text-white"
                autofocus
                @click="close">
                {{ t('close') }}
            </button>
        </div>
        <img
            v-if="picture"
            :src="picture.src"
            :alt="picture.alt"
            class="mx-auto max-h-[78dvh] max-w-full object-contain" />
    </dialog>
</template>
