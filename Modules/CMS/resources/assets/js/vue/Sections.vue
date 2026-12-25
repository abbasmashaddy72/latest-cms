<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Block from './Block.vue';
import { grid } from '../composables/website.js';
const props = defineProps({ sections: { type: Array, default: () => [] }, dark: { type: Boolean, default: false } });
const visible = ref(new Set());
const sectionRefs = ref([]);
let observer = null;

function observeSections() {
    if (typeof window === 'undefined' || !('IntersectionObserver' in window) || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
        visible.value = new Set(props.sections.map((_, i) => i));
        return;
    }
    observer?.disconnect();
    observer = new IntersectionObserver(
        (entries) => {
            const next = new Set(visible.value);
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    const idx = Number(entry.target.dataset.revealIndex);
                    if (!Number.isNaN(idx)) next.add(idx);
                    observer?.unobserve(entry.target);
                }
            }
            visible.value = next;
        },
        { threshold: 0.06, rootMargin: '0px 0px -30px 0px' },
    );
    for (const el of sectionRefs.value) {
        if (el) observer.observe(el);
    }
}

onMounted(() => nextTick(observeSections));
watch(() => props.sections, () => nextTick(observeSections), { deep: true });
onBeforeUnmount(() => observer?.disconnect());

const layouts = {
    '1by1': 'md:grid-cols-1',
    '1by2': 'md:grid-cols-2',
    '1by3': 'md:grid-cols-3',
    '1by4': 'md:grid-cols-4',
    '1:1': 'md:grid-cols-2',
    '1:2': 'md:grid-cols-[1fr_2fr]',
    '2:1': 'md:grid-cols-[2fr_1fr]',
};
const style = (section) => ({
    backgroundColor:
        section.background === 'color' && /^#[\da-f]{6}$/i.test(section.color)
            ? section.color
            : section.background === 'abstract'
              ? section.background_styles?.[props.dark ? 'dark_color' : 'light_color']
              : undefined,
    backgroundImage: section.background_image
        ? `url("${section.background_image.replaceAll('"', '%22')}")`
        : section.background === 'abstract'
          ? section.background_styles?.[props.dark ? 'dark' : 'light']
          : undefined,
    backgroundSize: section.background_styles?.size || 'cover',
    borderRadius: `${section.appearance?.corner_radius ?? 0}px`,
    paddingBlock: section.appearance?.padding != null ? `${section.appearance.padding}px` : 'var(--section-space)',
    '--section-duration': section.appearance?.animation_duration != null ? `${section.appearance.animation_duration}ms` : undefined,
});
</script>
<template>
    <section
        v-for="(section, i) in sections"
        :key="section.id || i"
        :id="section.id"
        ref="sectionRefs"
        :data-reveal-index="i"
        :data-section-animation="section.appearance?.animation_style && section.appearance.animation_style !== 'default' ? section.appearance.animation_style : undefined"
        class="section-reveal relative bg-cover bg-center"
        :class="[
            visible.has(i) ? 'is-visible' : '',
            section.appearance?.visibility === 'desktop'
                ? 'hidden md:block'
                : section.appearance?.visibility === 'mobile'
                  ? 'md:hidden'
                  : '',
        ]"
        :style="style(section)"
        :data-section="section.id">
        <div class="site-container">
            <header
                v-if="section.title || section.description"
                class="mb-10 max-w-3xl">
                <h2
                    v-if="section.title"
                    class="font-heading text-3xl font-bold tracking-tight md:text-4xl">
                    {{ section.title }}
                </h2>
                <p
                    v-if="section.description"
                    class="mt-4 text-lg whitespace-pre-line text-slate-600 dark:text-slate-300">
                    {{ section.description }}
                </p>
            </header>
            <div
                class="grid min-w-0"
                :class="layouts[section.layout] || 'md:grid-cols-1'"
                :style="{ gap: `${section.appearance?.gap ?? 24}px` }">
                <Block
                    v-for="(block, j) in section.blocks"
                    :key="j"
                    :block="block"
                    :uid="`${section.id || i}-${j}`" />
            </div>
        </div>
    </section>
</template>
