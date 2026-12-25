<script setup>
import { safeIcon, safeUrl } from '../../composables/website.js';
defineProps({ block: { type: Object, required: true } });
</script>
<template>
    <div
        class="flex flex-wrap gap-3"
        :class="{ 'justify-center': block.alignment === 'center', 'justify-end': block.alignment === 'right' }">
        <a
            v-for="(item, index) in block.items"
            :key="index"
            :href="safeUrl(item.url)"
            :class="index === 0 ? 'button-primary' : 'button-secondary'">
            <i
                v-if="item.icon || block.icon"
                :class="safeIcon(item.icon || block.icon)"
                class="me-2"
                aria-hidden="true"></i>
            {{ item.button || item.title }}
        </a>
    </div>
</template>
