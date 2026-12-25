<script setup>
import { computed } from 'vue';
import { blockComponents } from './blockRegistry.js';
import { useText, useWebsite } from '../composables/website.js';
const props = defineProps({ block: { type: Object, required: true }, uid: { type: String, required: true } });
const component = computed(() => blockComponents[props.block.name]);
const context = useWebsite();
const t = useText();
const alignment = computed(
    () => ({ left: 'text-start', center: 'text-center', right: 'text-end' })[props.block.alignment] || 'text-start',
);
</script>

<template>
    <div
        v-if="component || context.preview"
        class="min-w-0"
        :class="alignment"
        :data-block="block.name"
        :style="{
            '--radius': block.appearance?.corner_radius != null ? `${block.appearance.corner_radius}px` : undefined,
            opacity: block.appearance?.opacity ?? 1,
            padding: `${block.appearance?.padding ?? 0}px`,
        }">
        <component
            :is="component"
            v-if="component"
            :block="block"
            :uid="uid" />
        <p
            v-else
            class="surface p-6"
            role="status">
            {{ t('unsupported_block') }}
        </p>
    </div>
</template>
