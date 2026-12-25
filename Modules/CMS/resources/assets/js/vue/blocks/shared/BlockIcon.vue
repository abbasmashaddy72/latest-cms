<script setup>
import { safeIcon } from '../../../composables/website.js';
defineProps({ icon: String });
</script>
<template>
    <span
        v-if="icon"
        class="icon-chip mb-5 inline-flex size-14 shrink-0 items-center justify-center rounded-[var(--radius)] text-2xl text-[var(--brand-icon)]">
        <i
            :class="safeIcon(icon)"
            aria-hidden="true"></i>
    </span>
</template>
