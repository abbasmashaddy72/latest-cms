<script setup>
import { safeUrl, useText } from '../../../composables/website.js';
defineProps({ item: { type: Object, required: true }, button: Boolean });
const t = useText();
const isCurrentPage = (url) => {
    if (typeof window === 'undefined' || !url) return false;
    try {
        return new URL(safeUrl(url), window.location.href).pathname === window.location.pathname;
    } catch {
        return false;
    }
};
</script>

<template>
    <h3
        v-if="item.title"
        class="content-title font-heading text-xl font-bold tracking-tight">
        {{ item.title }}
    </h3>
    <div
        v-if="item.html"
        class="content-body prose mt-4 max-w-none text-sm text-slate-700 dark:text-slate-300 dark:prose-invert"
        v-html="item.html"></div>
    <p
        v-if="item.message"
        class="content-body mt-4 text-sm leading-relaxed whitespace-pre-line text-slate-700 dark:text-slate-300">
        {{ item.message }}
    </p>
    <a
        v-if="item.url && safeUrl(item.url) !== '#' && !isCurrentPage(item.url)"
        :href="safeUrl(item.url)"
        class="mt-6"
        :class="
            button
                ? 'button-primary button-elevated'
                : 'content-link inline-flex items-center gap-3 text-sm font-bold text-[var(--brand-ink)]'
        ">
        {{ item.button || t('read_more') }}
        <span
            class="content-link__arrow ms-3"
            aria-hidden="true">
            ↗
        </span>
    </a>
    <a
        v-if="item.download && safeUrl(item.download) !== '#'"
        :href="safeUrl(item.download)"
        class="button-secondary button-elevated mt-4">
        <i
            class="ri-download-2-line me-2"
            aria-hidden="true"></i>
        {{ t('download') }}
    </a>
</template>
