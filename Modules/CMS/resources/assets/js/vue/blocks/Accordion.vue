<script setup>
import BlockIcon from './shared/BlockIcon.vue';
defineProps({ block: { type: Object, required: true } });
</script>
<template>
    <div class="grid gap-4">
        <details
            v-for="(item, index) in block.items"
            :key="index"
            class="surface surface-card surface-interactive group p-6 open:shadow-sm">
            <summary
                class="accordion-toggle flex cursor-pointer list-none items-center gap-4 font-semibold [&::-webkit-details-marker]:hidden">
                <BlockIcon
                    v-if="item.icon || block.icon"
                    :icon="item.icon || block.icon"
                    class="!mb-0 !size-10 !text-lg" />
                <span class="flex-1">{{ item.title }}</span>
                <i
                    class="ri-add-line text-xl transition group-open:rotate-45 group-open:text-[var(--brand-ink)]"
                    aria-hidden="true"></i>
            </summary>
            <div
                class="prose mt-5 max-w-none text-sm dark:prose-invert"
                v-html="item.html"></div>
        </details>
    </div>
</template>
