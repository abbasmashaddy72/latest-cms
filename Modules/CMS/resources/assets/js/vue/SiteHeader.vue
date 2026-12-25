<script setup>
import { computed } from 'vue';
import { useText, safeUrl } from '../composables/website.js';
import NavigationLink from './NavigationLink.vue';
const props = defineProps({ site: Object, dark: Boolean, menuOpen: Boolean });
defineEmits(['toggle-menu', 'toggle-mode']);
const t = useText();
const menus = computed(() => props.site.menus?.header || []);
const logoStyle = computed(() => {
    const s = props.site.settings || {};
    if (s.logo_sizing === 'height_auto') {
        return { width: `${s.logo_width || 160}px`, height: 'auto', maxHeight: '48px' };
    }

    return { height: `${Math.min(56, s.logo_height || 44)}px`, width: 'auto' };
});
</script>
<template>
    <header
        :data-header="site.header"
        class="site-header-shell z-40 border-b border-slate-200/70 dark:border-slate-800"
        :class="[
            site.settings?.sticky_header ? 'sticky top-0' : 'relative',
            site.header === 'colored' ? 'site-header--colored bg-[var(--brand)] text-[var(--brand-contrast)]' : 'surface rounded-none',
        ]">
        <div
            v-if="site.header === 'colored'"
            class="border-b border-white/15 px-6 py-2 text-center text-xs tracking-wide">
            {{ site.description }}
        </div>
        <div class="site-container flex h-20 items-center justify-between gap-4">
            <a
                :href="safeUrl(site.home)"
                class="brand-lockup font-heading flex shrink-0 items-center gap-2.5 text-lg font-bold whitespace-nowrap xl:text-xl">
                <img
                    v-if="site.logo || site.dark_logo"
                    :src="dark || site.header === 'colored' ? (site.dark_logo || site.logo) : (site.logo || site.dark_logo)"
                    :alt="site.title"
                    :style="logoStyle"
                    class="object-contain" />
                <span
                    v-else
                    class="brand-badge flex size-10 shrink-0 items-center justify-center rounded-xl bg-[var(--brand)] text-white">
                    <i
                        class="ri-shield-check-line"
                        aria-hidden="true"></i>
                </span>
                <span v-if="!site.logo && !site.dark_logo">{{ site.title }}</span>
            </a>
            <nav
                class="site-nav hidden items-center gap-1 lg:flex xl:gap-2"
                :aria-label="t('main_navigation')">
                <NavigationLink
                    v-for="(item, index) in menus"
                    :key="index"
                    :item="item" />
            </nav>
            <div class="flex shrink-0 items-center gap-2">
                <a
                    v-for="(button, index) in site.settings?.header_buttons || []"
                    :key="index"
                    :href="safeUrl(button.url)"
                    class="button-primary hidden !min-h-10 !px-4 !py-2 text-xs whitespace-nowrap md:inline-flex xl:text-sm"
                    :class="site.header === 'colored' ? '!bg-white !text-slate-900' : ''">
                    {{ button.label }}
                </a>
                <a
                    v-if="site.authenticated"
                    :href="site.admin_url || '/admin'"
                    class="button-secondary hidden !min-h-10 !px-4 !py-2 text-xs whitespace-nowrap md:inline-flex xl:text-sm"
                    :class="site.header === 'colored' ? '!border-white/40 !text-white hover:!bg-white/10' : ''">
                    CMS Admin
                </a>
                <details
                    v-if="site.locales?.length > 1"
                    class="relative">
                    <summary
                        class="toolbar-button cursor-pointer rounded-xl p-3"
                        :aria-label="t('language')">
                        <i
                            class="ri-translate-2"
                            aria-hidden="true"></i>
                    </summary>
                    <div
                        class="surface nav-dropdown absolute end-0 top-full min-w-44 p-2 text-slate-900 dark:text-white">
                        <a
                            v-for="locale in site.locales"
                            :key="locale.code"
                            :href="safeUrl(locale.url)"
                            class="nav-sub-link block rounded-lg p-2 hover:bg-slate-100 dark:hover:bg-slate-800">
                            {{ locale.name }}
                        </a>
                    </div>
                </details>
                <button
                    type="button"
                    class="toolbar-button rounded-xl p-3 transition hover:bg-slate-500/10"
                    :aria-label="t('toggle_theme')"
                    :aria-pressed="dark"
                    @click="$emit('toggle-mode')">
                    <i
                        :class="dark ? 'ri-sun-line' : 'ri-moon-line'"
                        aria-hidden="true"></i>
                </button>
                <button
                    type="button"
                    class="toolbar-button rounded-xl p-3 lg:hidden"
                    :aria-label="t('menu')"
                    :aria-expanded="menuOpen"
                    aria-controls="mobile-menu"
                    @click="$emit('toggle-menu')">
                    <i
                        :class="menuOpen ? 'ri-close-line' : 'ri-menu-3-line'"
                        aria-hidden="true"></i>
                </button>
            </div>
        </div>
        <nav
            v-if="menuOpen"
            id="mobile-menu"
            class="surface site-mobile-menu max-h-[65vh] overflow-y-auto rounded-none px-5 py-5 text-slate-900 shadow-xl lg:hidden dark:text-white"
            :aria-label="t('mobile_navigation')">
            <NavigationLink
                v-for="(item, index) in menus"
                :key="index"
                :item="item"
                mobile />
            <a
                v-for="(button, index) in site.settings?.header_buttons || []"
                :key="'b' + index"
                :href="safeUrl(button.url)"
                class="button-primary mt-3 w-full">
                {{ button.label }}
            </a>
            <a
                v-if="site.authenticated"
                :href="site.admin_url || '/admin'"
                class="button-secondary mt-2 w-full">
                CMS Admin
            </a>
        </nav>
    </header>
</template>
