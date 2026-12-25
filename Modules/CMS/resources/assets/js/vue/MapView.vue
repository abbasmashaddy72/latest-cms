<script setup>
import { computed, ref, onMounted, onBeforeUnmount, watch, nextTick } from 'vue';
import { useText } from '../composables/website.js';
import '../../../../../Filament/resources/assets/leaflet/leaflet.css';
const props = defineProps({
    location: Object,
    embedUrl: String,
    provider: { type: String, default: 'openstreetmap' },
    height: { type: Number, default: 360 },
    zoom: { type: Number, default: 14 },
});
const root = ref(null),
    error = ref(false),
    consent = ref(false);
const t = useText();
const validLocation = computed(
    () =>
        props.location?.latitude != null &&
        props.location?.longitude != null &&
        Number.isFinite(Number(props.location.latitude)) &&
        Number.isFinite(Number(props.location.longitude)) &&
        Math.abs(Number(props.location.latitude)) <= 90 &&
        Math.abs(Number(props.location.longitude)) <= 180,
);
const googleEmbedUrl = computed(() => {
    if (props.provider !== 'google_maps' || !validLocation.value) return null;
    const lat = Number(props.location.latitude);
    const lng = Number(props.location.longitude);
    const z = Math.max(1, Math.min(19, props.zoom || 14));

    return `https://maps.google.com/maps?q=${lat},${lng}&z=${z}&output=embed`;
});
let map,
    generation = 0;
async function draw() {
    if (typeof window === 'undefined') return;
    const version = ++generation;
    error.value = false;
    if (map) {
        map.remove();
        map = null;
    }
    const lat = Number(props.location?.latitude),
        lng = Number(props.location?.longitude);
    if (
        !root.value ||
        !validLocation.value ||
        !Number.isFinite(lat) ||
        !Number.isFinite(lng) ||
        Math.abs(lat) > 90 ||
        Math.abs(lng) > 180
    )
        return;
    try {
        await import('../../../../../Filament/resources/assets/leaflet/leaflet-src.js');
        if (version !== generation || !root.value) return;
        const L = globalThis.leaflet || globalThis.L;
        map = L.map(root.value, { scrollWheelZoom: false }).setView([lat, lng], Math.max(1, Math.min(19, props.zoom)));
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        }).addTo(map);
        L.circleMarker([lat, lng], {
            radius: 9,
            color: '#1d4ed8',
            fillColor: '#38bdf8',
            fillOpacity: 0.9,
            weight: 3,
        }).addTo(map);
        nextTick(() => map?.invalidateSize());
    } catch {
        error.value = true;
    }
}
onMounted(draw);
watch(() => [props.location, props.zoom], draw, { deep: true, flush: 'post' });
onBeforeUnmount(() => {
    generation++;
    map?.remove();
});
const validEmbed = (value) => {
    try {
        const u = new URL(value);
        return (
            u.protocol === 'https:' &&
            ((u.hostname === 'www.openstreetmap.org' && u.pathname === '/export/embed.html') ||
                (['www.google.com', 'maps.google.com'].includes(u.hostname) &&
                    (u.pathname === '/maps/embed' || u.pathname.startsWith('/maps/embed/'))))
        );
    } catch {
        return false;
    }
};
</script>
<template>
    <div
        class="relative overflow-hidden rounded-[var(--radius)] bg-slate-200 text-slate-900"
        :style="{ minHeight: `${Math.max(200, Math.min(700, height))}px` }"
        data-map-view>
        <iframe
            v-if="googleEmbedUrl"
            :src="googleEmbedUrl"
            :title="t('our_location')"
            loading="lazy"
            referrerpolicy="no-referrer-when-downgrade"
            class="w-full border-0"
            :style="{ height: `${Math.max(200, Math.min(700, height))}px` }"></iframe>
        <div
            v-else-if="validLocation"
            ref="root"
            class="w-full"
            :style="{ height: `${Math.max(200, Math.min(700, height))}px` }"
            :aria-label="t('our_location')"></div>
        <template v-else-if="validEmbed(embedUrl)">
            <iframe
                v-if="consent"
                :src="embedUrl"
                :title="t('our_location')"
                loading="lazy"
                referrerpolicy="no-referrer"
                class="w-full border-0"
                :style="{ height: `${Math.max(200, Math.min(700, height))}px` }"></iframe>
            <button
                v-else
                type="button"
                class="absolute inset-0 flex flex-col items-center justify-center gap-4 font-semibold"
                @click="consent = true">
                <i
                    class="ri-map-pin-line text-4xl"
                    aria-hidden="true"></i>
                {{ t('load_map') }}
            </button>
        </template>
        <p
            v-else
            class="p-8 text-sm">
            {{ t('location_unset') }}
        </p>
        <p
            v-if="error"
            role="status"
            class="p-4">
            {{ t('map_unavailable') }}
        </p>
    </div>
</template>
