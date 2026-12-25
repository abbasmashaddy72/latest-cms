<script setup>
import BlockGrid from './shared/BlockGrid.vue';
import BlockIcon from './shared/BlockIcon.vue';
import CardContent from './shared/CardContent.vue';
defineProps({ block: { type: Object, required: true } });
</script>
<template>
    <BlockGrid
        :block="block"
        v-slot="{ item }">
        <article
            class="surface surface-card surface-interactive group h-full overflow-hidden transition duration-[var(--duration)] hover:shadow-lg">
            <img
                v-if="item.image"
                :src="item.image"
                :alt="item.title"
                loading="lazy"
                class="aspect-[16/9] w-full object-cover transition duration-500 group-hover:scale-[1.03]" />
            <div class="p-7">
                <BlockIcon
                    v-if="!item.image"
                    :icon="item.icon || block.icon" />
                <CardContent :item="item" />
            </div>
        </article>
    </BlockGrid>
</template>
