<script setup>
import BlockGrid from '../shared/BlockGrid.vue';
import { useText } from '../../../composables/website.js';
defineProps({ block: { type: Object, required: true } });
const t = useText();
const rating = (item) => Math.max(0, Math.min(5, Math.round(Number(item.rating) || 0)));
</script>
<template>
    <BlockGrid
        :block="block"
        v-slot="{ item }">
        <figure class="surface flex h-full flex-col gap-6 p-7">
            <p
                v-if="rating(item)"
                class="text-lg tracking-wider text-amber-500"
                :aria-label="t('star_rating', { rating: rating(item) })">
                <span aria-hidden="true">{{ '★'.repeat(rating(item)) }}{{ '☆'.repeat(5 - rating(item)) }}</span>
            </p>
            <blockquote class="flex-1 text-lg leading-relaxed whitespace-pre-line">
                {{ item.message || item.description }}
            </blockquote>
            <figcaption
                class="flex items-center gap-4 border-t border-slate-200 pt-5 font-semibold dark:border-slate-700">
                <img
                    v-if="item.image"
                    :src="item.image"
                    :alt="item.title"
                    loading="lazy"
                    class="size-14 rounded-full object-cover" />
                {{ item.title }}
            </figcaption>
        </figure>
    </BlockGrid>
</template>
