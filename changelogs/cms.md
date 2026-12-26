# CMS Workspace Changelog

All notable changes, enhancements, and publishing features for administrators and content editors in the CMS Workspace are documented in this file.

---

## [2026-12-26]

### [Verified] Blog pagination mode setting & styled pagination controls
- **Commit:** `8651b9f`
- **Status:** Verified – Browser & Livewire verification
- **Verified At:** 2026-12-26 12:20:00
- **Category:** Content Management & UX
- **Description:**
  - Added `pagination_mode` (`Auto load on scroll` vs `Previous & Next buttons`) under Website Settings -> Navigation.
  - Hid `Previous` and `Next` links when auto-scroll lazy loading is enabled, and styled `Previous` / `Next` buttons when button pagination is selected.

### [Verified] Dedicated `/blogs` feed, latest-first sorting, mobile Reels/Shorts view & 8 unique blog covers
- **Commit:** `525a3b7`, `c1e1437`, `93f03ae`
- **Status:** Verified – Desktop & Mobile (`390x844`) browser verification
- **Verified At:** 2026-12-26 12:02:00
- **Category:** Editorial & Content
- **Description:**
  - Added `/blogs` route (`PageController::blogsShow`) sorted latest-first (`COALESCE(publish_at, created_at) DESC`) with `IntersectionObserver` on-scroll lazy loading.
  - Added `has_reels` (`Has Blogs / Mobile Shorts View`) toggle to `PageConfigurationForm` and `pages` table, rendering an Instagram/Shorts-style vertical snap-scroll feed on mobile.
  - Generated and seeded 8 unique cardiology blog cover images and hid redundant self-link `Learn more` buttons on dedicated doctor profile pages.

### [Verified] Blog content layout, cover images, dedicated doctor pages & Heartlink Cardiology theme
- **Commit:** `5b53269`, `671b198`, `128ce88`, `fe6e986`
- **Status:** Verified – Fresh migration, seeder & browser verification
- **Verified At:** 2026-12-26 11:48:00
- **Category:** Theme & Editorial
- **Description:**
  - Fixed blog post article width (`surface` + `prose prose-lg max-w-none`), excerpt formatting, and featured cover image rendering in `PublicWebsitePayload` and `WebsiteApp.vue`.
  - Added dedicated profile pages (`/dr-shabbir-ali-shaik`, `/dr-ateeq-ur-rehman`) with credentials, specializations, and clinic hours.
  - Tightly cropped light and dark Heartlink logo assets (`HLCC Logo.png`, `HLCC W Logo.png`) and matched the seeded `cardiology` glass theme (`#18256E` / `#9E0C0C`) and `crimson_pulse` gradient to the logo palette.

### [Verified] Per-section scroll animations, staggered cascades & Techwind-inspired presets
- **Commit:** `f5b3e48`, `3596430`, `8cf5fdd`, `469096d`
- **Status:** Verified – Light & Dark mode browser verification
- **Verified At:** 2026-12-26 03:50:00
- **Category:** Theme & Motion
- **Description:**
  - Added per-section `animation_style` and `animation_duration` controls in `SectionBuilderForm`, `IntersectionObserver` reveal in `Sections.vue`, and staggered card cascade transitions in `vue.css`.
  - Added Techwind-inspired theme presets (`cardiology`, `techwind_indigo`, `techwind_event`, `techwind_cyber`, `techwind_hospital`, `techwind_cafe`, `techwind_saas`, `emerald_glass`, `rose_quartz`, `obsidian_teal`) and 12 new gradients/abstracts.
  - Fixed header height stability across Light/Dark mode toggles and refined dark/glass contrast across `Accordion`, `Tabs`, `Map`, `FormVerification`, and `Hero`.

### [Verified] Platform Settings, dark/light logos, mobile navigation & SQLite concurrency
- **Commit:** `3a205a5`, `5b11448`, `dca4b54`, `784123c`, `015f7e5`, `d724b00`, `4917bef`, `60f1f64`
- **Status:** Verified – Fresh migration, seeder & browser verification
- **Verified At:** 2026-12-26 03:17:00
- **Category:** Platform & Media
- **Description:**
  - Ported tenant-free `PlatformSettings` (`Branding`, `Color Palette`, `Look & Feel`, `Localization`), wired `PanelMedia` signed URLs onto the admin panel, and added `dark_logo_url` (`Website logo (Dark mode)`).
  - Removed redundant `General`, `Advanced`, and `Reusable header/footer` fields; switched doctors to `card.left`, removed redundant service icon badges, and displayed all 8 services on `/services`.
  - Configured SQLite `WAL`, `busy_timeout=5000`, `IMMEDIATE` transaction mode, and file cache to eliminate concurrent `/cms-media` lock errors.

---

## [2026-12-25]

### [Verified] Draft/publish workflow, logo sizing, footers, map provider & Heartlink seeder
- **Commit:** `e8f4b5d`, `453e0f8`, `cf294c0`, `566307d`, `3a429f3`, `7e7fbad`, `fb62e1b`, `b8677ca`, `8e8fcde`, `a1d4f17`, `9033b8a`, `62acffe`, `a6db82d`, `1143744`, `19aaee4`
- **Status:** Verified – Page save/publish/unpublish & Website Settings checks
- **Verified At:** 2026-12-25 21:08:00
- **Category:** Content Management
- **Description:**
  - Wrapped draft save + publish inside an atomic transaction (`EditsDrafts`), made `slug` optional on front pages, fixed TipTap `BlockSchema` normalization, and fixed `DraftMedia` enum unwrapping.
  - Added `logo_sizing` (`width_auto`/`height_auto`), `footer_primary` & `footer_secondary` menus, `map_provider` (`OpenStreetMap` / `Google Maps (Free)` / `Hide Map`), localized date pickers, and removed guest header `Login` button.
  - Scrubbed all legacy branding strings and rebuilt clean `cms` and `central` changelogs.

### [Verified] Single-DB Filament Admin panel, Vite SPA & Heartlink foundation
- **Commit:** `87ab2ce`, `97064af`, `077d071`, `2f7fa0a`, `3055b67`, `61080cb`, `65a25dd`, `7ec4355`, `cd523a2`, `e3ce7c4`, `9161677`, `c4488c5`, `2be40a4`, `0dc067a`, `779715c`, `6815059`, `8b2f627`, `4a1de24`, `e351caf`, `e0812e8`, `4e1641d`
- **Status:** Verified – Initial application bootstrap & end-to-end panel checks
- **Verified At:** 2026-12-25 14:30:00
- **Category:** Architecture & Foundation
- **Description:**
  - Installed Laravel, integrated modular `Base`, `Filament`, `CMS`, `IAM`, `Developer`, and `Security` packages, and removed all multi-tenancy (`Tenant`) dependencies in favor of a single-database architecture using `CentralUser`.
  - Configured modular Vite + Tailwind CSS + Vue SPA rendering, enabled `BlockTypeResource` discovery, wired `ThemeService` and `IntegrationServiceProvider`s, and created the initial `HeartlinkWebsiteSeeder`.
