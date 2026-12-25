<script setup>
import BlockGrid from '../shared/BlockGrid.vue';
import CardContent from '../shared/CardContent.vue';
defineProps({ block: { type: Object, required: true } });
</script>
<template>
    <BlockGrid
        :block="block"
        v-slot="{ item }">
        <article
            class="surface flex h-full flex-col overflow-hidden transition duration-[var(--duration)] hover:shadow-lg sm:flex-row sm:flex-row-reverse">
            <img
                v-if="item.image"
                :src="item.image"
                :alt="item.title"
                loading="lazy"
                class="aspect-[4/3] w-full object-cover sm:aspect-auto sm:w-2/5" />
            <div class="flex-1 p-7">
                <CardContent :item="item" />
            </div>
        </article>
    </BlockGrid>
</template>
