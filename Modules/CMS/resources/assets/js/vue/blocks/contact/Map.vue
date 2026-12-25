<script setup>
import MapView from '../../MapView.vue';
import { safeUrl, useText, useWebsite } from '../../../composables/website.js';
defineProps({ block: { type: Object, required: true } });
const context = useWebsite();
const t = useText();
</script>
<template>
    <div class="grid gap-6">
        <article
            v-for="(item, index) in block.items"
            :key="index"
            class="surface overflow-hidden p-5 md:p-7">
            <h3 class="font-heading mb-4 text-xl font-bold">{{ item.title || t('our_location') }}</h3>
            <MapView
                v-if="context.site.settings?.map_provider !== 'none'"
                :location="item.map ? undefined : context.site.contact?.location"
                :embed-url="item.map"
                :provider="context.site.settings?.map_provider || 'openstreetmap'"
                :height="context.site.settings?.map_height"
                :zoom="context.site.settings?.map_zoom" />
            <p
                v-if="item.message"
                class="mt-4 text-sm leading-relaxed whitespace-pre-line">
                {{ item.message }}
            </p>
            <a
                v-if="safeUrl(item.url) !== '#'"
                :href="safeUrl(item.url)"
                target="_blank"
                rel="noopener noreferrer"
                class="mt-5 inline-flex items-center gap-2 font-semibold text-[var(--brand-ink)] hover:underline">
                {{ item.button || t('open_map') }}
                <i
                    class="ri-external-link-line"
                    aria-hidden="true"></i>
            </a>
        </article>
    </div>
</template>
