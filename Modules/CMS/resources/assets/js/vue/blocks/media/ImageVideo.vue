<script setup>
import { ref } from 'vue';
import { safeUrl, useText } from '../../../composables/website.js';
defineProps({ block: { type: Object, required: true } });
const playing = ref({});
const t = useText();
</script>
<template>
    <div class="grid gap-6">
        <figure
            v-for="(item, index) in block.items"
            :key="index"
            class="surface overflow-hidden p-5">
            <iframe
                v-if="playing[index] && item.video"
                :src="item.video"
                :title="item.title || t('video')"
                class="w-full rounded-[var(--radius)] border-0"
                :style="{ aspectRatio: block.ratio || '16/9' }"
                allow="fullscreen; picture-in-picture"
                referrerpolicy="strict-origin-when-cross-origin"></iframe>
            <img
                v-else-if="item.image"
                :src="item.image"
                :alt="item.title"
                loading="lazy"
                class="w-full rounded-[var(--radius)] object-cover"
                :style="{ aspectRatio: block.ratio || '16/9' }" />
            <figcaption
                v-if="item.title"
                class="font-heading mt-5 text-xl font-bold">
                {{ item.title }}
            </figcaption>
            <p
                v-if="item.message"
                class="mt-3 text-sm leading-relaxed whitespace-pre-line text-slate-600 dark:text-slate-300">
                {{ item.message }}
            </p>
            <template v-if="item.video && !playing[index]">
                <button
                    type="button"
                    class="button-primary mt-5"
                    @click="playing[index] = true">
                    <i
                        class="ri-play-circle-line me-2"
                        aria-hidden="true"></i>
                    {{ item.button || t('load_video') }}
                </button>
                <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">{{ t('external_content') }}</p>
            </template>
            <a
                v-else-if="!item.video && safeUrl(item.url) !== '#'"
                :href="safeUrl(item.url)"
                target="_blank"
                rel="noopener noreferrer"
                class="button-secondary mt-5">
                {{ item.button || t('watch_video') }}
            </a>
        </figure>
    </div>
</template>
