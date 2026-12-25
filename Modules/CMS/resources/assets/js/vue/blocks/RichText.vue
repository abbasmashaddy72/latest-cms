<script setup>
defineProps({ block: { type: Object, required: true } });
</script>
<template>
    <div class="grid gap-6">
        <article
            v-for="(item, index) in block.items"
            :key="index"
            class="prose max-w-none dark:prose-invert"
            v-html="item.html"></article>
    </div>
</template>
