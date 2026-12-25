<script setup>
import { safeUrl, safeIcon } from '../composables/website.js';
defineProps({ item: Object, mobile: Boolean });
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
    <details
        v-if="item.children?.length"
        class="relative"
        :class="mobile ? 'py-2' : ''">
        <summary class="nav-link nav-link--summary cursor-pointer rounded-xl py-2 font-medium">
            {{ item.label }}
        </summary>
        <div
            class="surface nav-dropdown z-40 min-w-56 p-2 text-slate-900 shadow-xl dark:text-white"
            :class="mobile ? '' : 'absolute start-0 top-full'">
            <a
                v-for="(child, index) in item.children"
                :key="index"
                :href="safeUrl(child.url)"
                :target="child.external ? '_blank' : undefined"
                :rel="child.external ? 'noopener noreferrer' : undefined"
                class="nav-sub-link block rounded-xl px-4 py-3 hover:bg-slate-100 dark:hover:bg-slate-800">
                {{ child.label }}
            </a>
        </div>
    </details>
    <a
        v-else
        :href="safeUrl(item.url)"
        :target="item.external ? '_blank' : undefined"
        :rel="item.external ? 'noopener noreferrer' : undefined"
        :aria-current="active(item.url) ? 'page' : undefined"
        class="nav-link rounded-xl py-2 text-sm font-medium whitespace-nowrap transition"
        :class="[mobile ? 'nav-link--mobile block px-2 py-3' : 'px-2.5 xl:px-3', active(item.url) ? 'nav-link--active' : '']">
        <i
            v-if="item.icon"
            :class="safeIcon(item.icon)"
            class="nav-link__icon"
            aria-hidden="true"></i>
        {{ item.label }}
    </a>
</template>
