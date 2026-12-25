<script setup>
import Hero from '../Hero.vue';
defineProps({ block: { type: Object, required: true } });
</script>
<template>
    <Hero
        v-if="block.items?.length"
        :hero="{
            type: block.slides ? 'sliders' : 'image',
            alignment: block.alignment,
            items: block.items.map((item) => ({ ...item, description: item.description || item.message })),
        }"
        heading-tag="h2" />
</template>
