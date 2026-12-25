<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { safeIcon, useText } from '../../../composables/website.js';
const props = defineProps({
    block: { type: Object, required: true },
    uid: { type: String, required: true },
    vertical: Boolean,
});
const items = computed(() => props.block.items || []);
const selected = ref(0);
const t = useText();
watch(items, () => {
    selected.value = Math.min(selected.value, Math.max(0, items.value.length - 1));
});
async function select(index) {
    if (!items.value.length) return;
    selected.value = (index + items.value.length) % items.value.length;
    await nextTick();
    document.getElementById(`${props.uid}-tab-${selected.value}`)?.focus();
}
function navigate(event) {
    const next = props.vertical ? 'ArrowDown' : 'ArrowRight';
    const previous = props.vertical ? 'ArrowUp' : 'ArrowLeft';
    if (![next, previous, 'Home', 'End'].includes(event.key)) return;
    event.preventDefault();
    select(
        event.key === 'Home'
            ? 0
            : event.key === 'End'
              ? items.value.length - 1
              : selected.value + (event.key === next ? 1 : -1),
    );
}
</script>
<template>
    <div
        v-if="items.length"
        class="surface overflow-hidden p-5 md:p-8"
        :class="vertical ? 'grid gap-6 md:grid-cols-[minmax(10rem,1fr)_3fr]' : ''">
        <div
            role="tablist"
            :aria-label="t('content_tabs')"
            :aria-orientation="vertical ? 'vertical' : 'horizontal'"
            class="flex gap-2 overflow-auto"
            :class="vertical ? 'flex-col' : 'mb-6 border-b border-slate-200 pb-4 dark:border-slate-700'"
            @keydown="navigate">
            <button
                v-for="(item, index) in items"
                :id="`${uid}-tab-${index}`"
                :key="index"
                type="button"
                role="tab"
                :aria-controls="`${uid}-panel-${index}`"
                :aria-selected="selected === index"
                :tabindex="selected === index ? 0 : -1"
                class="flex shrink-0 items-center gap-2 rounded-[var(--radius)] px-5 py-3 text-start text-sm font-semibold transition"
                :class="
                    selected === index
                        ? 'bg-[var(--brand)] text-[var(--brand-contrast)] shadow-sm'
                        : 'text-slate-700 hover:bg-slate-900/5 dark:text-slate-200 dark:hover:bg-white/10'
                "
                @click="selected = index">
                <i
                    v-if="item.icon || block.icon"
                    :class="safeIcon(item.icon || block.icon)"
                    aria-hidden="true"></i>
                {{ item.title }}
            </button>
        </div>
        <section
            v-for="(item, index) in items"
            v-show="selected === index"
            :id="`${uid}-panel-${index}`"
            :key="index"
            role="tabpanel"
            :aria-labelledby="`${uid}-tab-${index}`"
            tabindex="0"
            class="min-w-0 py-3">
            <h3 class="font-heading mb-4 text-xl font-bold">{{ item.title }}</h3>
            <div
                class="prose max-w-none dark:prose-invert"
                v-html="item.html"></div>
        </section>
    </div>
</template>
