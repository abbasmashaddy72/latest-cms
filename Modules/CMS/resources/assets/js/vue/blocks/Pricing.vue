<script setup>
import BlockGrid from './shared/BlockGrid.vue';
import BlockIcon from './shared/BlockIcon.vue';
import { safeUrl, useText } from '../../composables/website.js';
defineProps({ block: { type: Object, required: true } });
const t = useText();
</script>
<template>
    <BlockGrid
        :block="block"
        v-slot="{ item }">
        <article class="surface surface-card surface-interactive flex h-full flex-col items-start p-7 md:p-9">
            <BlockIcon :icon="item.icon || block.icon" />
            <h3 class="font-heading text-xl font-bold">{{ item.title }}</h3>
            <p
                v-if="item.number"
                class="font-heading my-6 text-4xl font-extrabold tracking-tight text-[var(--brand-ink)]">
                {{ item.number }}
            </p>
            <p
                v-if="item.message"
                class="mt-4 text-sm whitespace-pre-line text-slate-600 dark:text-slate-300">
                {{ item.message }}
            </p>
            <div
                v-if="item.html"
                class="my-6 prose max-w-none flex-1 text-sm dark:prose-invert"
                v-html="item.html"></div>
            <a
                v-if="safeUrl(item.url) !== '#'"
                :href="safeUrl(item.url)"
                class="button-primary mt-6 w-full">
                {{ item.button || t('contact_us') }}
            </a>
        </article>
    </BlockGrid>
</template>
