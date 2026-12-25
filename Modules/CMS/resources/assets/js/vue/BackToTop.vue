<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useText } from '../composables/website.js';
const visible = ref(false);
const t = useText();
function update() {
    visible.value = window.scrollY > 500;
}
function scroll() {
    window.scrollTo({
        top: 0,
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
    });
    document.getElementById('main-content')?.focus({ preventScroll: true });
}
onMounted(() => {
    update();
    window.addEventListener('scroll', update, { passive: true });
});
onBeforeUnmount(() => window.removeEventListener('scroll', update));
</script>
<template>
    <button
        v-show="visible"
        type="button"
        class="button-primary fixed end-5 bottom-28 z-30 !size-12 !p-0 shadow-lg lg:bottom-8"
        :aria-label="t('back_to_top')"
        @click="scroll">
        <i
            class="ri-arrow-up-line text-xl"
            aria-hidden="true"></i>
    </button>
</template>
