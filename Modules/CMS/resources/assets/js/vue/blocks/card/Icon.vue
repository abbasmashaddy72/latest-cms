<script setup>
import BlockGrid from '../shared/BlockGrid.vue';
import CardContent from '../shared/CardContent.vue';
import BlockIcon from '../shared/BlockIcon.vue';
defineProps({ block: { type: Object, required: true } });
</script>
<template>
    <BlockGrid
        :block="block"
        v-slot="{ item }">
        <article class="surface h-full overflow-hidden transition duration-[var(--duration)] hover:shadow-lg">
            <div class="p-7 text-center">
                <BlockIcon :icon="item.icon || block.icon" />
                <CardContent :item="item" />
            </div>
        </article>
    </BlockGrid>
</template>
