<script setup>
import { computed, ref } from 'vue';
import { grid, useText } from '../../../composables/website.js';
const props = defineProps({ block: { type: Object, required: true }, items: Array });
const content = computed(() => props.items || props.block.items || []);
const track = ref(null);
const t = useText();
function slide(direction) {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const rtl = getComputedStyle(track.value).direction === 'rtl';
    track.value?.scrollBy({
        left: direction * (rtl ? -1 : 1) * track.value.clientWidth * 0.85,
        behavior: reduced ? 'instant' : 'smooth',
    });
}
</script>

<template>
    <div class="min-w-0">
        <div
            v-if="block.slides && content.length > 1"
            class="mb-5 flex justify-end gap-2">
            <button
                type="button"
                class="button-secondary"
                :aria-label="t('previous')"
                @click="slide(-1)">
                <i
                    class="ri-arrow-left-line"
                    aria-hidden="true"></i>
            </button>
            <button
                type="button"
                class="button-secondary"
                :aria-label="t('next')"
                @click="slide(1)">
                <i
                    class="ri-arrow-right-line"
                    aria-hidden="true"></i>
            </button>
        </div>
        <div
            ref="track"
            class="grid min-w-0"
            :class="
                block.slides
                    ? 'snap-x snap-mandatory auto-cols-[minmax(0,86%)] grid-flow-col overflow-x-auto pb-4 sm:auto-cols-[minmax(0,44%)] lg:auto-cols-[minmax(0,32%)]'
                    : ['grid-cols-1', grid(block.columns)]
            "
            :style="{ gap: `${block.appearance?.gap ?? 24}px` }"
            :tabindex="block.slides ? 0 : undefined"
            :aria-label="block.slides ? t('content_carousel') : undefined"
            :role="block.slides ? 'region' : undefined">
            <div
                v-for="(item, index) in content"
                :key="item.id ?? index"
                class="min-w-0"
                :class="block.slides ? 'snap-start' : ''">
                <slot
                    :item="item"
                    :index="index"></slot>
            </div>
        </div>
    </div>
</template>
