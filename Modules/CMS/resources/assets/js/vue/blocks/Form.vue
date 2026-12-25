<script setup>
import FormView from '../FormView.vue';
import { useText, useWebsite } from '../../composables/website.js';
defineProps({ block: { type: Object, required: true }, uid: { type: String, required: true } });
const t = useText();
const context = useWebsite();
</script>
<template>
    <FormView
        v-if="block.form"
        :form="block.form"
        :uid="uid" />
    <p
        v-else-if="context.preview"
        class="surface p-6"
        role="status">
        {{ t('form_unavailable') }}
    </p>
</template>
