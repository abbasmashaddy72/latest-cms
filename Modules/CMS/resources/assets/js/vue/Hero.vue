<script setup>
import { ref, computed, nextTick } from 'vue';
import { safeUrl, useText } from '../composables/website.js';
const props = defineProps({
    hero: Object,
    headingTag: { type: String, default: 'h1', validator: (value) => ['h1', 'h2'].includes(value) },
    hasSiteBackground: { type: Boolean, default: false },
});
const index = ref(0),
    videoOpen = ref(false);
const item = computed(() => props.hero.items[index.value] || {});
const t = useText();
const videoDialog = ref(null);
async function openVideo() {
    videoOpen.value = true;
    await nextTick();
    videoDialog.value?.showModal();
}
const move = (delta) => (index.value = (index.value + delta + props.hero.items.length) % props.hero.items.length);
</script>
<template>
    <section
        class="hero-section relative overflow-hidden bg-gradient-to-br from-blue-50 via-slate-50 to-cyan-50 dark:from-slate-900 dark:via-slate-950 dark:to-blue-950/40">
        <div
            class="site-container relative grid items-center gap-12 py-16 md:min-h-[620px] md:grid-cols-2 md:py-24"
            :class="hero.alignment === 'right' ? 'md:[&>div:first-child]:order-2' : ''">
            <div class="max-w-2xl">
                <p
                    class="hero-badge mb-5 inline-flex items-center gap-2 rounded-full border border-[var(--brand)]/20 bg-white/70 px-4 py-2 text-xs font-semibold tracking-widest text-[var(--brand-ink)] uppercase dark:bg-slate-900">
                    <i
                        class="ri-shield-check-line"
                        aria-hidden="true"></i>
                    {{ t('hero_eyebrow') }}
                </p>
                <component
                    :is="headingTag"
                    class="font-heading leading-[1.08] tracking-tight text-balance"
                    :class="headingTag === 'h2' ? 'text-3xl md:text-5xl' : ''">
                    {{ item.title }}
                </component>
                <div
                    v-if="item.html"
                    class="prose mt-7 max-w-xl dark:prose-invert"
                    v-html="item.html"></div>
                <p
                    v-else
                    class="mt-7 max-w-xl text-lg leading-relaxed text-slate-600 dark:text-slate-300">
                    {{ item.description }}
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a
                        v-if="item.url && item.url !== '#'"
                        :href="safeUrl(item.url)"
                        class="button-primary button-elevated">
                        {{ item.button || t('explore') }}
                        <span
                            class="ms-4"
                            aria-hidden="true">
                            ↗
                        </span>
                    </a>
                    <button
                        v-if="hero.type === 'image_with_video' && hero.video"
                        type="button"
                        class="button-secondary button-elevated"
                        @click="openVideo">
                        {{ t('watch_video') }}
                    </button>
                </div>
            </div>
            <div class="relative">
                <div
                    v-if="item.image"
                    class="hero-visual-frame overflow-hidden rounded-[var(--radius)] bg-slate-200 shadow-2xl shadow-blue-950/10">
                    <img
                        :src="item.image"
                        :alt="item.title"
                        class="aspect-[4/3] w-full object-cover"
                        fetchpriority="high" />
                </div>
                <div
                    v-else
                    class="surface hero-fallback-card surface-card relative flex aspect-[4/3] flex-col justify-end overflow-hidden bg-gradient-to-br from-[var(--brand)] to-slate-950 p-10 text-white shadow-2xl">
                    <i
                        class="ri-shield-check-line absolute end-5 top-3 text-[12rem] text-white/10"
                        aria-hidden="true"></i>
                    <p class="relative mb-4 text-sm tracking-widest text-white/70 uppercase">
                        {{ t('hero_card_label') }}
                    </p>
                    <p class="font-heading relative max-w-sm text-3xl leading-tight font-bold">
                        {{ t('hero_card_title') }}
                    </p>
                    <div class="relative mt-8 flex items-center gap-3 border-t border-white/20 pt-6 text-sm">
                        <i
                            class="ri-checkbox-circle-line text-2xl text-cyan-200"
                            aria-hidden="true"></i>
                        {{ t('hero_card_note') }}
                    </div>
                </div>
            </div>
        </div>
        <div
            v-if="hero.type === 'sliders' && hero.items.length > 1"
            class="site-container flex items-center gap-3 pb-8">
            <button
                type="button"
                class="button-secondary button-elevated"
                :aria-label="t('previous')"
                @click="move(-1)">
                ←
            </button>
            <span role="status">{{ index + 1 }} / {{ hero.items.length }}</span>
            <button
                type="button"
                class="button-secondary button-elevated"
                :aria-label="t('next')"
                @click="move(1)">
                →
            </button>
        </div>

        <dialog
            ref="videoDialog"
            class="w-[min(96vw,80rem)] max-w-none rounded-2xl bg-slate-950 p-5 text-white backdrop:bg-slate-950/90"
            :aria-label="t('video')"
            @close="videoOpen = false">
            <div class="mb-4 flex justify-end">
                <button
                    type="button"
                    class="button-secondary !text-white"
                    autofocus
                    @click="videoDialog.close()">
                    {{ t('close') }}
                </button>
            </div>
            <iframe
                v-if="videoOpen"
                :src="hero.video"
                :title="t('video')"
                class="aspect-video w-full"
                allow="fullscreen; picture-in-picture"
                referrerpolicy="strict-origin-when-cross-origin"></iframe>
        </dialog>
    </section>
</template>
