<script setup>
import BlockGrid from '../shared/BlockGrid.vue';
import { safeUrl, useText } from '../../../composables/website.js';
defineProps({ block: { type: Object, required: true } });
const t = useText();
</script>
<template>
    <BlockGrid
        :block="block"
        v-slot="{ item }">
        <article class="surface flex h-full flex-col items-start gap-5 p-7">
            <h3
                v-if="item.title"
                class="font-heading text-xl font-bold">
                {{ item.title }}
            </h3>
            <p
                v-if="item.message || item.description"
                class="flex-1 leading-relaxed whitespace-pre-line text-slate-600 dark:text-slate-300">
                {{ item.message || item.description }}
            </p>
            <a
                v-if="safeUrl(item.url) !== '#'"
                :href="safeUrl(item.url)"
                class="button-primary">
                {{ item.button || t('contact_us') }}
                <i
                    class="ri-arrow-right-up-line ms-3"
                    aria-hidden="true"></i>
            </a>
        </article>
    </BlockGrid>
</template>
