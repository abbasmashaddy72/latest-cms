<script setup>
import Tabs from './Tabs.vue';
defineProps({ block: { type: Object, required: true }, uid: { type: String, required: true } });
</script>
<template>
    <Tabs
        :block="block"
        :uid="uid"
        vertical />
</template>
