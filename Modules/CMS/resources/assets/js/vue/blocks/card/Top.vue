<script setup>
import BlockGrid from '../shared/BlockGrid.vue';
import CardContent from '../shared/CardContent.vue';
defineProps({ block: { type: Object, required: true } });
</script>
<template>
    <BlockGrid
        :block="block"
        v-slot="{ item }">
        <article class="surface h-full overflow-hidden transition duration-[var(--duration)] hover:shadow-lg">
            <img
                v-if="item.image"
                :src="item.image"
                :alt="item.title"
                loading="lazy"
                class="aspect-[16/10] w-full object-cover" />
            <div class="p-7">
                <CardContent
                    :item="item"
                    button />
            </div>
        </article>
    </BlockGrid>
</template>
