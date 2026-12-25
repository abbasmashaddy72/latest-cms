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
                class="group block w-full overflow-hidden rounded-[var(--radius)]"
                :aria-label="t('view_image')"
                @click="open(item, $event)">
                <img
                    :src="item.src"
                    :alt="item.alt"
                    loading="lazy"
                    class="aspect-[4/3] w-full object-cover transition duration-[var(--duration)] group-hover:scale-105 motion-reduce:transform-none" />
            </button>
        </BlockGrid>
    </MediaLightbox>
</template>
