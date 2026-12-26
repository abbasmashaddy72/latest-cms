<script setup>
import { computed, nextTick, ref, shallowRef, provide, onMounted, onUnmounted, watch } from 'vue';
import SiteHeader from './SiteHeader.vue';
import SiteFooter from './SiteFooter.vue';
import MobileNavigation from './MobileNavigation.vue';
import Hero from './Hero.vue';
import BackToTop from './BackToTop.vue';
import Sections from './Sections.vue';
import { safeUrl } from '../composables/website.js';
import { themeColorTokens } from '../composables/themeContrast.js';
const props = defineProps({ payload: { type: Object, required: true } });
const current = shallowRef(props.payload);
const site = computed(() => current.value.site);
const page = computed(() => current.value.page);
const settings = computed(() => site.value.settings || {});
provide('website', current);
const t = (key) => site.value.translations?.[key] || key.replaceAll('_', ' ');
const dark = ref(site.value.mode === 'dark');
const menuOpen = ref(false);
const hasImageBackground = computed(
    () => settings.value.background_type === 'image' && Boolean(site.value.background_image_url),
);
const imageBlur = computed(() => {
    const requested = Number(site.value.background_blur ?? settings.value.background_blur);
    return Number.isFinite(requested) ? Math.max(4, Math.min(40, requested)) : 16;
});
const background = computed(() => {
    if (hasImageBackground.value) return 'none';
    if (['gradient', 'abstract'].includes(settings.value.background_type)) {
        return site.value.background_styles?.[dark.value ? 'dark' : 'light'] || 'none';
    }
    return 'none';
});
const colors = computed(() => themeColorTokens(site.value.primary, dark.value));
const style = computed(() => ({
    backgroundImage: background.value,
    backgroundColor: ['gradient', 'abstract'].includes(settings.value.background_type)
        ? site.value.background_styles?.[dark.value ? 'dark_color' : 'light_color'] ||
          (dark.value ? '#020617' : '#f8fafc')
        : hasImageBackground.value
          ? dark.value
              ? '#020617'
              : '#f8fafc'
          : undefined,
    backgroundSize: ['gradient', 'abstract'].includes(settings.value.background_type)
        ? site.value.background_styles?.size || 'cover'
        : 'cover',
    backgroundAttachment: 'fixed',
    '--brand': colors.value.primary,
    '--brand-contrast': colors.value.onPrimary,
    '--brand-ink': colors.value.ink,
    '--brand-icon': colors.value.icon,
    '--brand-chip-bg': colors.value.chipBackground,
    '--brand-chip-border': colors.value.chipBorder,
    '--theme-secondary': site.value.palette?.[1] || settings.value.accent_color,
    '--theme-tertiary': site.value.palette?.[2] || settings.value.accent_color,
    '--theme-quaternary': site.value.palette?.[3] || site.value.primary,
    '--theme-quinary': site.value.palette?.[4] || settings.value.accent_color,
    '--accent': settings.value.accent_color,
    '--radius': `${site.value.radius}px`,
    '--blur': `${site.value.blur}px`,
    '--opacity': site.value.opacity,
    '--body-font': `'${site.value.body_font}', system-ui, sans-serif`,
    '--heading-font': `'${site.value.heading_font}', system-ui, sans-serif`,
    '--body-size': `${settings.value.body_size || 16}px`,
    '--heading-size': `${settings.value.heading_size || 56}px`,
    '--body-weight': settings.value.body_weight || 400,
    '--heading-weight': settings.value.heading_weight || 700,
    '--line-height': settings.value.line_height || 1.6,
    '--section-space': `${settings.value.section_spacing || 72}px`,
    '--content-width': `${settings.value.content_width || 1280}px`,
    '--border-width': `${settings.value.border_width ?? 1}px`,
    '--duration': `${settings.value.animation_duration ?? 200}ms`,
    '--surface-elevation': `${settings.value.surface_elevation ?? site.value.surface_elevation ?? 20}px`,
    '--site-background-image': hasImageBackground.value
        ? `url("${site.value.background_image_url.replaceAll('"', '%22')}")`
        : 'none',
    '--site-background-blur': `${imageBlur.value}px`,
    '--glass-alpha': Math.min(0.83, Math.max(0.38, Number(site.value.opacity ?? 0.85) * 0.77)),
    '--site-background-overlay': dark.value
        ? 'linear-gradient(135deg, rgb(2 6 23 / 0.58), rgb(15 23 42 / 0.52))'
        : 'linear-gradient(135deg, rgb(248 250 252 / 0.78), rgb(248 250 252 / 0.62))',
}));
watch(
    dark,
    (value) => {
        if (typeof document !== 'undefined') document.documentElement.classList.toggle('dark', value);
    },
    { immediate: true },
);
onMounted(() => {
    let stored;
    if (!current.value.preview) {
        try {
            stored = localStorage.getItem('website-mode');
        } catch {}
    }
    dark.value = ['dark', 'light'].includes(stored)
        ? stored === 'dark'
        : site.value.mode === 'dark' ||
          (site.value.mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
});
function toggleMode() {
    dark.value = !dark.value;
    if (!current.value.preview) {
        try {
            localStorage.setItem('website-mode', dark.value ? 'dark' : 'light');
        } catch {}
    }
}
// Hover/focus prefetch hides the server roundtrip on deliberate navigation.
// Small, short-lived per-tab cache: never persist tenant content or previews.
const navigationCache = new Map();
const navigationBusy = ref(false);
let navigationSequence = 0;
const navigationMime = 'application/vnd.cms.page+json';
const maxCachedPages = 10;
const cacheTtlMs = 15_000;
function eligibleLink(event) {
    const anchor = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (
        !anchor ||
        event.defaultPrevented ||
        ('button' in event && event.button !== 0) ||
        event.ctrlKey ||
        event.metaKey ||
        event.shiftKey ||
        event.altKey ||
        (anchor.target && anchor.target !== '_self') ||
        anchor.hasAttribute('download')
    )
        return null;
    const href = new URL(anchor.href, window.location.href);
    if (
        !['http:', 'https:'].includes(href.protocol) ||
        href.origin !== window.location.origin ||
        (href.hash && href.pathname === location.pathname && href.search === location.search) ||
        /\.(?:pdf|zip|webp|png|jpe?g|svg|xml|txt)$/i.test(href.pathname) ||
        /^\/(?:admin|cms|cadmin|portal|login|livewire|website-forms|cms-media|website-assets|plans)(?:\/|$)/i.test(
            href.pathname,
        )
    )
        return null;
    return href;
}
function loadCmsPage(url) {
    const key = url.href;
    const cached = navigationCache.get(key);
    if (cached && Date.now() - cached.createdAt < cacheTtlMs) return cached.promise;
    navigationCache.delete(key);
    const promise = fetch(key, {
        headers: { Accept: navigationMime, 'X-CMS-Navigation': '1' },
        credentials: 'same-origin',
    }).then(async (response) => {
        if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) {
            throw new Error('Not a public CMS page');
        }
        const data = await response.json();
        if (
            !data?.payload?.site ||
            !data?.payload?.page ||
            data.payload.preview ||
            !data?.meta?.title ||
            !data?.meta?.canonical
        )
            throw new Error('Invalid CMS payload');
        return { ...data, url: response.url };
    });
    navigationCache.set(key, { promise, createdAt: Date.now() });
    if (navigationCache.size > maxCachedPages) navigationCache.delete(navigationCache.keys().next().value);
    promise.catch(() => {
        if (navigationCache.get(key)?.promise === promise) navigationCache.delete(key);
    });
    return promise;
}
function prefetch(event) {
    if (current.value.preview || navigator.connection?.saveData) return;
    const url = eligibleLink(event);
    if (url) void loadCmsPage(url).catch(() => {});
}
async function navigate(url, push = true) {
    if (current.value.preview) return;
    const sequence = ++navigationSequence;
    navigationBusy.value = true;
    try {
        const next = await loadCmsPage(url);
        if (sequence !== navigationSequence) return;
        current.value = next.payload;
        document.title = next.meta.title;
        for (const name of ['description', 'robots']) {
            const tag = document.querySelector(`meta[name="${name}"]`);
            if (tag && typeof next.meta[name] === 'string') tag.content = next.meta[name];
        }
        const canonical = document.querySelector('link[rel="canonical"]');
        if (canonical) canonical.href = next.meta.canonical;
        if (push) history.pushState({ cms: true }, '', next.url);
        menuOpen.value = false;
        window.scrollTo({ top: 0, behavior: 'instant' });
    } catch {
        if (sequence === navigationSequence) window.location.assign(url.href);
    } finally {
        if (sequence === navigationSequence) navigationBusy.value = false;
    }
}
const paginationMode = computed(() => settings.value.pagination_mode || 'infinite_scroll');
const extraPosts = ref([...(current.value.page?.extra?.posts || [])]);
const nextPostsUrl = ref(current.value.page?.extra?.pagination?.next || null);
const loadingMorePosts = ref(false);
const postsSentinel = ref(null);
const mobileReelsSentinel = ref(null);
let postsObserver = null;

watch(
    () => current.value.page?.extra,
    (extra) => {
        extraPosts.value = [...(extra?.posts || [])];
        nextPostsUrl.value = extra?.pagination?.next || null;
        void nextTick(observePostsSentinel);
    },
    { deep: true },
);

async function loadMorePosts() {
    if (!nextPostsUrl.value || loadingMorePosts.value || current.value.preview) return;
    loadingMorePosts.value = true;
    try {
        const res = await fetch(nextPostsUrl.value, {
            headers: {
                'X-CMS-Navigation': '1',
                Accept: navigationMime,
            },
        });
        if (!res.ok) return;
        const data = await res.json();
        const incoming = data?.payload?.page?.extra?.posts || [];
        if (incoming.length) {
            extraPosts.value = [...extraPosts.value, ...incoming];
        }
        nextPostsUrl.value = data?.payload?.page?.extra?.pagination?.next || null;
    } catch {
        // Ignore transient scroll fetch errors
    } finally {
        loadingMorePosts.value = false;
    }
}

function observePostsSentinel() {
    postsObserver?.disconnect();
    if (typeof window === 'undefined' || !('IntersectionObserver' in window) || !nextPostsUrl.value) return;
    postsObserver = new IntersectionObserver(
        (entries) => {
            if (entries.some((e) => e.isIntersecting)) {
                void loadMorePosts();
            }
        },
        { rootMargin: '250px' },
    );
    if (paginationMode.value === 'infinite_scroll' && postsSentinel.value) {
        postsObserver.observe(postsSentinel.value);
    }
    if (mobileReelsSentinel.value) postsObserver.observe(mobileReelsSentinel.value);
}

function onPopState() {
    void navigate(new URL(window.location.href), false);
}
onMounted(() => {
    if (!current.value.preview) window.addEventListener('popstate', onPopState);
    void nextTick(observePostsSentinel);
});
onUnmounted(() => {
    window.removeEventListener('popstate', onPopState);
    postsObserver?.disconnect();
    navigationSequence++;
    navigationCache.clear();
});
function guardPreview(event) {
    if (current.value.preview) {
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (link && !link.getAttribute('href')?.startsWith('#')) event.preventDefault();
        return;
    }
    const href = eligibleLink(event);
    if (!href) return;
    event.preventDefault();
    navigate(href);
}
</script>
<template>
    <div
        :style="style"
        :data-surface="site.surface"
        :data-background-type="hasImageBackground ? 'image' : 'none'"
        :data-color-mode="dark ? 'dark' : 'light'"
        :data-enhanced-glass="(site.enhanced_glass ?? settings.enhanced_glass) !== false ? '1' : '0'"
        :data-high-contrast-text="(site.high_contrast_text ?? settings.high_contrast_text) !== false ? '1' : '0'"
        :data-animation="settings.animation_style || 'fade_up'"
        class="website min-h-screen bg-slate-50 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100"
        :class="settings.mobile_navigation ? 'pb-20 lg:pb-0' : ''"
        @click.capture="guardPreview"
        @pointerover="prefetch"
        @focusin="prefetch">
        <div
            v-if="navigationBusy"
            role="status"
            aria-live="polite"
            class="pointer-events-none fixed top-0 left-0 z-[100] h-0.5 w-full overflow-hidden"
            :aria-label="t('loading_page')">
            <div class="h-full w-full origin-left animate-pulse bg-[var(--brand)]"></div>
        </div>
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:rounded-lg focus:bg-white focus:p-4 focus:text-slate-900">
            {{ t('skip_content') }}
        </a>
        <div
            v-if="current.preview"
            class="bg-amber-100 px-4 py-2 text-center text-xs font-semibold text-amber-950">
            {{ t('preview_notice') }}
        </div>
        <SiteHeader
            v-if="settings.show_header !== false"
            :site="site"
            :dark="dark"
            :menu-open="menuOpen"
            @toggle-menu="menuOpen = !menuOpen"
            @toggle-mode="toggleMode" />
        <Sections
            v-if="site.reusable_header?.length"
            :sections="site.reusable_header"
            :dark="dark" />
        <main
            id="main-content"
            tabindex="-1">
            <Hero
                v-if="page.hero?.items?.length"
                :hero="page.hero"
                :has-site-background="settings.background_type !== 'none'" />
            <div
                v-else-if="!page.is_home"
                class="site-container pt-10 pb-4 md:pt-12 md:pb-6">
                <p class="mb-4 text-xs font-bold tracking-[0.2em] text-[var(--brand-ink)] uppercase">
                    {{ site.title }}
                </p>
                <h1
                    class="font-heading max-w-4xl text-balance"
                    :class="page.is_home ? 'mx-auto' : ''">
                    {{ page.title }}
                </h1>
                <p
                    v-if="page.description"
                    class="mt-6 text-lg text-slate-600 dark:text-slate-300"
                    :class="[
                        page.kind === 'post' ? 'max-w-4xl' : 'max-w-2xl',
                        page.is_home ? 'mx-auto' : '',
                    ]">
                    {{ page.description }}
                </p>
                <div
                    v-if="page.kind === 'post' && (page.category || page.published_at)"
                    class="mt-5 flex flex-wrap items-center gap-3 text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                    <span
                        v-if="page.category"
                        class="rounded-full bg-[var(--brand)]/10 px-3 py-1 text-[var(--brand-ink)]">
                        {{ page.category }}
                    </span>
                    <span v-if="page.published_at">{{ page.published_at }}</span>
                </div>
            </div>
            <div
                v-if="page.image"
                class="site-container pb-8">
                <img
                    :src="page.image"
                    :alt="page.title"
                    class="aspect-[21/9] max-h-[460px] w-full rounded-[var(--radius)] object-cover shadow-lg" />
            </div>
            <div
                v-if="page.body_html"
                class="site-container pb-14">
                <article class="surface p-6 md:p-10">
                    <div
                        class="prose prose-lg max-w-none prose-slate dark:prose-invert prose-headings:font-heading prose-a:text-[var(--brand-ink)]"
                        v-html="page.body_html"></div>
                </article>
            </div>
            <div
                v-if="page.attachments?.images?.length"
                class="site-container grid gap-4 pb-10 md:grid-cols-3">
                <img
                    v-for="(image, i) in page.attachments.images"
                    :key="i"
                    :src="image"
                    :alt="page.title"
                    loading="lazy"
                    class="rounded-[var(--radius)]" />
            </div>
            <div
                v-if="page.attachments?.documents?.length"
                class="site-container flex flex-wrap gap-3 pb-10">
                <a
                    v-for="(document, i) in page.attachments.documents"
                    :key="i"
                    :href="document"
                    class="button-secondary">
                    {{ t('download') }} {{ i + 1 }}
                </a>
            </div>
            <Sections
                :sections="page.sections || []"
                :dark="dark" />
            <template v-if="extraPosts.length">
                <!-- Mobile Reels / YouTube Shorts vertical swipe feed when enabled on page -->
                <div
                    v-if="page.has_reels || page.kind === 'blogs'"
                    class="site-container pb-8 md:hidden">
                    <div
                        class="h-[calc(100dvh-7.5rem)] snap-y snap-mandatory overflow-y-auto rounded-[var(--radius)] shadow-2xl">
                        <article
                            v-for="(post, idx) in extraPosts"
                            :key="'reel-' + post.url"
                            class="relative flex h-full w-full shrink-0 snap-start flex-col justify-end overflow-hidden bg-slate-950 text-white">
                            <img
                                v-if="post.image"
                                :src="post.image"
                                :alt="post.title"
                                loading="lazy"
                                class="absolute inset-0 h-full w-full object-cover" />
                            <div class="absolute inset-0 bg-gradient-to-t from-slate-950 via-slate-950/65 to-slate-950/20"></div>
                            <div class="relative z-10 flex flex-col gap-3 p-6 pb-8">
                                <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                                    <span
                                        v-if="post.category"
                                        class="rounded-full bg-[var(--brand)] px-3 py-1 text-white">
                                        {{ post.category }}
                                    </span>
                                    <span
                                        v-if="post.published_at"
                                        class="text-white/80">
                                        {{ post.published_at }}
                                    </span>
                                </div>
                                <h2 class="font-heading text-2xl font-bold leading-snug text-white">
                                    {{ post.title }}
                                </h2>
                                <p
                                    v-if="post.excerpt"
                                    class="line-clamp-3 text-sm leading-relaxed text-slate-200">
                                    {{ post.excerpt }}
                                </p>
                                <div class="mt-2 flex items-center justify-between gap-3">
                                    <a
                                        :href="safeUrl(post.url)"
                                        class="button-primary !min-h-11 !px-5 !py-2.5 text-sm">
                                        Learn More
                                        <span
                                            class="ms-2"
                                            aria-hidden="true">↗</span>
                                    </a>
                                    <span
                                        v-if="idx < extraPosts.length - 1 || nextPostsUrl"
                                        class="inline-flex items-center gap-1 text-xs font-medium text-white/75">
                                        <i
                                            class="ri-arrow-up-line"
                                            aria-hidden="true"></i>
                                        Swipe up
                                    </span>
                                </div>
                            </div>
                        </article>
                        <div
                            v-if="nextPostsUrl"
                            ref="mobileReelsSentinel"
                            class="flex h-20 snap-start items-center justify-center bg-slate-950 text-xs text-slate-300">
                            {{ loadingMorePosts ? 'Loading more posts...' : 'Scroll for more' }}
                        </div>
                    </div>
                </div>

                <!-- Standard Grid (Desktop, or Mobile when Reels is off) -->
                <div
                    class="site-container grid gap-7 pb-10 md:grid-cols-2 lg:grid-cols-3"
                    :class="page.has_reels || page.kind === 'blogs' ? 'hidden md:grid' : ''">
                    <article
                        v-for="post in extraPosts"
                        :key="post.url"
                        class="surface surface-card surface-interactive group flex h-full flex-col overflow-hidden">
                        <a
                            :href="safeUrl(post.url)"
                            class="block overflow-hidden">
                            <img
                                v-if="post.image"
                                :src="post.image"
                                :alt="post.title"
                                loading="lazy"
                                class="aspect-[16/9] w-full object-cover transition duration-500 group-hover:scale-[1.04]" />
                        </a>
                        <div class="flex flex-1 flex-col p-6 md:p-7">
                            <div
                                v-if="post.category || post.published_at"
                                class="mb-3 flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-500 dark:text-slate-400">
                                <span
                                    v-if="post.category"
                                    class="rounded-full bg-[var(--brand)]/10 px-2.5 py-0.5 text-[var(--brand-ink)]">
                                    {{ post.category }}
                                </span>
                                <span v-if="post.published_at">{{ post.published_at }}</span>
                            </div>
                            <h2 class="font-heading text-xl font-bold leading-snug">
                                <a
                                    :href="safeUrl(post.url)"
                                    class="transition hover:text-[var(--brand-ink)]">
                                    {{ post.title }}
                                </a>
                            </h2>
                            <p
                                v-if="post.excerpt"
                                class="mt-3 flex-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                {{ post.excerpt }}
                            </p>
                            <a
                                :href="safeUrl(post.url)"
                                class="content-link mt-5 inline-flex items-center gap-1.5 text-sm font-semibold">
                                <span>Read Article</span>
                                <span
                                    class="content-link__arrow"
                                    aria-hidden="true">↗</span>
                            </a>
                        </div>
                    </article>
                </div>

                <!-- On-scroll lazy loader sentinel -->
                <div
                    v-if="paginationMode === 'infinite_scroll' && nextPostsUrl"
                    ref="postsSentinel"
                    class="site-container flex justify-center pb-14"
                    :class="page.has_reels || page.kind === 'blogs' ? 'hidden md:flex' : ''">
                    <button
                        type="button"
                        class="button-secondary !min-h-11 px-6 text-sm"
                        :disabled="loadingMorePosts"
                        @click="loadMorePosts">
                        {{ loadingMorePosts ? 'Loading more articles...' : 'Load more articles' }}
                    </button>
                </div>
            </template>
            <nav
                v-if="paginationMode === 'buttons' && page.extra?.pagination && (page.extra.pagination.previous || page.extra.pagination.next)"
                class="site-container flex items-center justify-between gap-4 pb-14"
                :class="page.has_reels || page.kind === 'blogs' ? 'hidden md:flex' : ''"
                :aria-label="t('pagination')">
                <a
                    v-if="page.extra.pagination.previous"
                    :href="safeUrl(page.extra.pagination.previous)"
                    class="button-secondary !min-h-11 gap-2 px-5 text-sm">
                    <i
                        class="ri-arrow-left-line"
                        aria-hidden="true"></i>
                    <span>{{ t('previous') }}</span>
                </a>
                <span v-else></span>
                <a
                    v-if="page.extra.pagination.next"
                    :href="safeUrl(page.extra.pagination.next)"
                    class="button-primary !min-h-11 gap-2 px-6 text-sm">
                    <span>{{ t('next') }}</span>
                    <i
                        class="ri-arrow-right-line"
                        aria-hidden="true"></i>
                </a>
            </nav>
            <div
                v-if="page.extra?.maps"
                class="site-container grid gap-6 pb-16 md:grid-cols-3">
                <a
                    v-for="item in page.extra.maps"
                    :key="item.type"
                    :href="safeUrl(item.url)"
                    class="surface p-6">
                    {{ item.type }} ({{ item.count }})
                </a>
            </div>
            <div
                v-if="page.extra?.plans"
                class="site-container grid gap-6 pb-16 md:grid-cols-3">
                <article
                    v-for="plan in page.extra.plans"
                    :key="plan.id || plan.title"
                    class="surface p-8">
                    <h2 class="font-heading text-2xl font-bold">{{ plan.title || plan.name }}</h2>
                    <p class="mt-4">{{ plan.description }}</p>
                    <ul class="my-5 space-y-2">
                        <li
                            v-for="feature in plan.features"
                            :key="String(feature)">
                            {{ typeof feature === 'string' ? feature : feature.label }}
                        </li>
                    </ul>
                    <a
                        :href="safeUrl(plan.contact_url)"
                        class="button-primary">
                        {{ t('contact_us') }}
                    </a>
                </article>
            </div>
        </main>
        <Sections
            v-if="site.reusable_footer?.length"
            :sections="site.reusable_footer"
            :dark="dark" />
        <SiteFooter
            v-if="settings.show_footer !== false"
            :site="site" />
        <MobileNavigation
            v-if="settings.mobile_navigation !== false"
            :site="site"
            @more="menuOpen = !menuOpen" />
        <BackToTop />
    </div>
</template>
