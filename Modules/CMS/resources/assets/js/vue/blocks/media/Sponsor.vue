<script setup>
import { computed } from 'vue';
import BlockGrid from '../shared/BlockGrid.vue';
import MediaLightbox from '../shared/MediaLightbox.vue';
import { useText } from '../../../composables/website.js';
const props = defineProps({ block: { type: Object, required: true } });
const t = useText();
const pictures = computed(() =>
    (props.block.items || []).flatMap((item) =>
        [...new Set(item.images?.length ? item.images : item.image ? [item.image] : [])].map((src) => ({
            src,
            alt: item.title || t('image'),
        })),
    ),
);
</script>
<template>
    <MediaLightbox v-slot="{ open }">
        <BlockGrid
            :block="block"
            :items="pictures"
            v-slot="{ item }">
            <button
                type="button"
                class="surface flex h-36 w-full items-center justify-center p-6"
                :aria-label="t('view_image')"
                @click="open(item, $event)">
                <img
                    :src="item.src"
                    :alt="item.alt"
                    loading="lazy"
                    class="max-h-full max-w-full object-contain grayscale transition duration-[var(--duration)] hover:grayscale-0" />
            </button>
        </BlockGrid>
    </MediaLightbox>
</template>
