<script setup>
import { computed } from 'vue';
import { safeUrl, safeIcon, useText } from '../composables/website.js';
const props = defineProps({ site: Object });
defineEmits(['more']);
const t = useText();
const all = computed(() => props.site.menus?.mobile || []);
const count = computed(() => Math.max(2, Math.min(5, props.site.settings?.mobile_items || 4)));
const items = computed(() => all.value.slice(0, all.value.length > count.value ? count.value - 1 : count.value));
const active = (url) => {
    if (typeof window === 'undefined') return false;
    try {
        return new URL(url, location.href).pathname === location.pathname;
    } catch {
        return false;
    }
};
</script>
<template>
    <nav
        v-if="all.length"
        class="surface fixed inset-x-0 bottom-0 z-40 flex rounded-none border-t px-2 pt-2 shadow-2xl lg:hidden"
        style="padding-bottom: max(0.5rem, env(safe-area-inset-bottom))"
        :aria-label="t('quick_navigation')">
        <a
            v-for="(item, i) in items"
            :key="i"
            :href="safeUrl(item.url)"
            :aria-current="active(item.url) ? 'page' : undefined"
            class="flex min-h-14 min-w-0 flex-1 flex-col items-center justify-center gap-1 rounded-xl px-2 text-xs"
            :class="active(item.url) ? 'bg-[var(--brand)]/10 font-bold text-[var(--brand-ink)]' : ''">
            <i
                :class="safeIcon(item.icon)"
                class="text-xl"
                aria-hidden="true"></i>
            <span
                v-if="site.settings?.mobile_labels !== false"
                class="max-w-full truncate">
                {{ item.label }}
            </span>
        </a>
        <button
            v-if="all.length > count"
            type="button"
            class="flex min-h-14 flex-1 flex-col items-center justify-center gap-1 text-xs"
            @click="$emit('more')">
            <i
                class="ri-menu-line text-xl"
                aria-hidden="true"></i>
            {{ t('more') }}
        </button>
    </nav>
</template>
