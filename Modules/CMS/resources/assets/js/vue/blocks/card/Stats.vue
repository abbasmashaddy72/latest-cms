<script setup>
import BlockGrid from '../shared/BlockGrid.vue';
import BlockIcon from '../shared/BlockIcon.vue';
defineProps({ block: { type: Object, required: true } });
</script>
<template>
    <BlockGrid
        :block="block"
        v-slot="{ item }">
        <article class="surface surface-card surface-interactive flex h-full flex-col overflow-hidden">
            <img
                v-if="item.image"
                :src="item.image"
                :alt="item.title"
                loading="lazy"
                class="aspect-[16/9] w-full object-cover" />
            <div class="flex flex-1 flex-col items-start p-7">
                <BlockIcon :icon="item.icon || block.icon" />
                <p class="font-heading text-5xl font-extrabold tracking-tight text-[var(--brand-ink)]">
                    {{ item.number }}
                </p>
                <h3 class="font-heading mt-4 text-lg font-bold">{{ item.title }}</h3>
                <p
                    v-if="item.message"
                    class="mt-3 text-sm leading-relaxed whitespace-pre-line text-slate-600 dark:text-slate-300">
                    {{ item.message }}
                </p>
            </div>
        </article>
    </BlockGrid>
</template>
