<script setup>
import { computed } from 'vue';
import { useText, safeUrl } from '../composables/website.js';
import MapView from './MapView.vue';
const props = defineProps({ site: Object });
const t = useText();
const logoStyle = computed(() => {
    const s = props.site.settings || {};
    if (s.logo_sizing === 'height_auto') {
        return { width: `${s.logo_width || 160}px`, height: 'auto' };
    }

    return { height: `${s.logo_height || 40}px`, width: 'auto' };
});
const primaryFooter = computed(() => props.site.menus?.footer_primary || props.site.menus?.footer || []);
const secondaryFooter = computed(() => props.site.menus?.footer_secondary || []);
const showMap = computed(() => props.site.settings?.map_provider !== 'none' && props.site.contact?.location?.latitude != null);
</script>
<template>
    <footer
        :data-footer="site.footer"
        class="mt-8 bg-slate-900 text-slate-200 dark:bg-slate-900/80">
        <div
            v-if="site.footer === 'dual_tone'"
            class="bg-[var(--brand)] text-[var(--brand-contrast)]">
            <div class="site-container flex flex-col justify-between gap-6 py-10 md:flex-row md:items-center">
                <h2 class="font-heading text-2xl font-bold">{{ site.settings?.footer_message || t('footer_cta') }}</h2>
                <a
                    v-if="site.contact?.link && site.contact.link !== '#'"
                    :href="safeUrl(site.contact.link)"
                    class="inline-flex rounded-xl bg-white px-6 py-3 font-bold text-slate-900">
                    {{ t('contact_us') }}
                    <span
                        class="ms-3"
                        aria-hidden="true">
                        ↗
                    </span>
                </a>
            </div>
        </div>
        <div class="site-container grid gap-10 py-16 md:grid-cols-12">
            <div :class="showMap ? 'md:col-span-4' : 'md:col-span-6'">
                <img
                    v-if="site.dark_logo || site.logo"
                    :src="site.dark_logo || site.logo"
                    :alt="site.title"
                    :style="logoStyle"
                    class="mb-4 object-contain" />
                <h2
                    v-else
                    class="font-heading text-2xl font-bold text-white">
                    {{ site.title }}
                </h2>
                <p class="mt-5 max-w-md leading-relaxed text-slate-400">{{ site.description }}</p>
                <p
                    v-if="site.footer === 'regular' && site.settings?.footer_message"
                    class="mt-4 text-slate-300">
                    {{ site.settings.footer_message }}
                </p>
                <address class="mt-6 space-y-3 text-sm text-slate-300 not-italic">
                    <p
                        v-if="site.contact?.address"
                        class="whitespace-pre-line">
                        {{ site.contact.address }}
                    </p>
                    <a
                        v-if="site.contact?.email"
                        :href="`mailto:${site.contact.email}`"
                        class="block transition hover:text-white">
                        {{ site.contact.email }}
                    </a>
                    <a
                        v-if="site.contact?.phone"
                        :href="`tel:${site.contact.phone}`"
                        class="block transition hover:text-white">
                        {{ site.contact.phone }}
                    </a>
                </address>
                <div class="mt-5 flex flex-wrap gap-4">
                    <a
                        v-if="site.contact?.social && site.contact.social !== '#'"
                        :href="safeUrl(site.contact.social)"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-sm underline">
                        {{ t('social') }}
                    </a>
                    <a
                        v-for="(link, i) in site.settings?.social_links || []"
                        :key="i"
                        :href="safeUrl(link.url)"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-sm underline underline-offset-4">
                        {{ link.label }}
                    </a>
                </div>
            </div>
            <nav
                v-if="primaryFooter.length"
                class="grid content-start gap-3 text-sm"
                :class="secondaryFooter.length ? (showMap ? 'md:col-span-2' : 'md:col-span-3') : (showMap ? 'md:col-span-4' : 'md:col-span-6')"
                :aria-label="t('footer_navigation')">
                <template
                    v-for="(item, index) in primaryFooter"
                    :key="index">
                    <a
                        :href="safeUrl(item.url)"
                        :target="item.external ? '_blank' : undefined"
                        :rel="item.external ? 'noopener noreferrer' : undefined"
                        class="font-medium text-white hover:underline">
                        {{ item.label }}
                    </a>
                    <a
                        v-for="(child, j) in item.children || []"
                        :key="j"
                        :href="safeUrl(child.url)"
                        class="ps-3 text-slate-400">
                        {{ child.label }}
                    </a>
                </template>
            </nav>
            <nav
                v-if="secondaryFooter.length"
                class="grid content-start gap-3 text-sm"
                :class="showMap ? 'md:col-span-2' : 'md:col-span-3'"
                aria-label="Secondary footer navigation">
                <template
                    v-for="(item, index) in secondaryFooter"
                    :key="index">
                    <a
                        :href="safeUrl(item.url)"
                        :target="item.external ? '_blank' : undefined"
                        :rel="item.external ? 'noopener noreferrer' : undefined"
                        class="font-medium text-white hover:underline">
                        {{ item.label }}
                    </a>
                    <a
                        v-for="(child, j) in item.children || []"
                        :key="j"
                        :href="safeUrl(child.url)"
                        class="ps-3 text-slate-400">
                        {{ child.label }}
                    </a>
                </template>
            </nav>
            <div
                v-if="showMap"
                class="md:col-span-4">
                <h3 class="mb-4 font-semibold text-white">{{ t('our_location') }}</h3>
                <MapView
                    :location="site.contact.location"
                    :provider="site.settings?.map_provider || 'openstreetmap'"
                    :height="220"
                    :zoom="site.settings?.map_zoom" />
            </div>
        </div>
        <div class="border-t border-white/10">
            <div class="site-container flex flex-wrap justify-between gap-3 py-6 text-xs text-slate-400">
                <span>© {{ new Date().getFullYear() }} {{ site.title }}. {{ t('rights_reserved') }}</span>
            </div>
        </div>
    </footer>
</template>
