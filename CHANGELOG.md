# CMS Changelog

All notable changes, enhancements, and fixes across the repository are documented in this file.

---

## [2026-12-26]

### [Verified] Use single root CHANGELOG.md and remove changelogs directory
- **Commit:** `aad0b8f`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Documentation
- **Description:**
  - refactor(changelog): use single root CHANGELOG.md and remove changelogs directory

### [Verified] Update cms and central changelogs across all 56 commits
- **Commit:** `74f0ca8`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Documentation
- **Description:**
  - docs(changelog): update cms and central changelogs across all 56 commits

### [Verified] Add pagination_mode setting (auto load on scroll vs Previous/Next buttons) and style pagination buttons
- **Commit:** `8651b9f`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Platform Infrastructure
- **Description:**
  - feat(cms): add pagination_mode setting (auto load on scroll vs Previous/Next buttons) and style pagination buttons

### [Verified] Use publish_at column in PageController post sorting and PublicWebsitePayload
- **Commit:** `525a3b7`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - fix(cms): use publish_at column in PageController post sorting and PublicWebsitePayload

### [Verified] Remove nonexistent media relation from Page query in PageController::blogsShow
- **Commit:** `c1e1437`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - fix(cms): remove nonexistent media relation from Page query in PageController::blogsShow

### [Verified] Add /blogs with lazy scroll loading, mobile Reels/Shorts feed toggle, 8 unique blog covers, and clean doctor profile pages
- **Commit:** `93f03ae`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - feat(cms): add /blogs with lazy scroll loading, mobile Reels/Shorts feed toggle, 8 unique blog covers, and clean doctor profile pages

### [Verified] Tightly crop transparent padding on light and dark Heartlink logos
- **Commit:** `5b53269`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - fix(cms): tightly crop transparent padding on light and dark Heartlink logos

### [Verified] Import Post in PublicWebsitePayload and use SmartImage in PageController::category
- **Commit:** `671b198`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - fix(cms): import Post in PublicWebsitePayload and use SmartImage in PageController::category

### [Verified] Match seeded Cardiology glass theme & crimson_pulse gradient to Heartlink logo palette
- **Commit:** `128ce88`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - feat(cms): match seeded Cardiology glass theme & crimson_pulse gradient to Heartlink logo palette

### [Verified] Fix blog post width & prose formatting, add blog cover images & cards, add dedicated doctor pages, and tune scroll animation timing
- **Commit:** `fe6e986`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - feat(cms): fix blog post width & prose formatting, add blog cover images & cards, add dedicated doctor pages, and tune scroll animation timing

### [Verified] Fix section-reveal .is-visible CSS specificity so revealed sections render at opacity 1
- **Commit:** `f5b3e48`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - fix(cms): fix section-reveal .is-visible CSS specificity so revealed sections render at opacity 1

### [Verified] Add per-section animation & speed controls, staggered card cascade, and Techwind-inspired presets/gradients
- **Commit:** `3596430`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - feat(cms): add per-section animation & speed controls, staggered card cascade, and Techwind-inspired presets/gradients

### [Verified] Add translation labels for new theme presets
- **Commit:** `8cf5fdd`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - fix(cms): add translation labels for new theme presets

### [Verified] Add scroll-reveal animations, iOS liquid glass & dark-mode contrast fixes, fixed header height, and Techwind-inspired theme/background presets
- **Commit:** `469096d`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - feat(cms): add scroll-reveal animations, iOS liquid glass & dark-mode contrast fixes, fixed header height, and Techwind-inspired theme/background presets

### [Verified] Sign private media URLs in PanelMedia and use Filament brandName alt
- **Commit:** `3a205a5`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Platform Infrastructure
- **Description:**
  - fix(filament): sign private media URLs in PanelMedia and use Filament brandName alt

### [Verified] Refine mobile nav contrast, clear/colored header, dual_tone/regular footer, and remove reusable header/footer fields
- **Commit:** `5b11448`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - fix(cms): refine mobile nav contrast, clear/colored header, dual_tone/regular footer, and remove reusable header/footer fields

### [Verified] Dark/light logos, contrast & glass fixes, wire PanelMedia logo, remove General/Advanced tabs
- **Commit:** `dca4b54`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - feat(cms,filament): dark/light logos, contrast & glass fixes, wire PanelMedia logo, remove General/Advanced tabs

### [Verified] Use IMMEDIATE transaction_mode on SQLite to prevent DEFERRED write-upgrade locks
- **Commit:** `784123c`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Database & Storage
- **Description:**
  - fix(db): use IMMEDIATE transaction_mode on SQLite to prevent DEFERRED write-upgrade locks

### [Verified] Enable SQLite WAL/busy_timeout and fix PlatformSettings surface access
- **Commit:** `015f7e5`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Database & Storage
- **Description:**
  - fix(db,filament): enable SQLite WAL/busy_timeout and fix PlatformSettings surface access

### [Verified] Display all 8 services on /services and tighten inner page title spacing
- **Commit:** `d724b00`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - fix(cms): display all 8 services on /services and tighten inner page title spacing

### [Verified] Render service images without icon, doctor card.left images, and PlatformSettings contexts
- **Commit:** `4917bef`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - fix(cms,filament): render service images without icon, doctor card.left images, and PlatformSettings contexts

### [Verified] Port PlatformSettings from cadmin and auto-seed Heartlink logo, doctor & service images
- **Commit:** `60f1f64`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - feat(cms,filament): port PlatformSettings from cadmin and auto-seed Heartlink logo, doctor & service images

### [Verified] Atomic draft publish transaction, clear stale draft_payload in seeder, add missing website labels, remove insure360 strings
- **Commit:** `e8f4b5d`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - fix(cms): atomic draft publish transaction, clear stale draft_payload in seeder, add missing website labels, remove insure360 strings

### [Verified] Add logo sizing, primary/secondary footers, map provider toggle, changelogs, home Hero, and fix media/date formats
- **Commit:** `453e0f8`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Documentation
- **Description:**
  - feat: add logo sizing, primary/secondary footers, map provider toggle, changelogs, home Hero, and fix media/date formats

### [Verified] Do not require slug when is_front_page is true
- **Commit:** `cf294c0`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - fix: do not require slug when is_front_page is true

### [Verified] Use valid ri-heart-pulse-line icon on Gallery page
- **Commit:** `566307d`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - fix: use valid ri-heart-pulse-line icon on Gallery page

### [Verified] Use valid RemixIcon names on Gallery page in HeartlinkWebsiteSeeder
- **Commit:** `3a429f3`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - fix: use valid RemixIcon names on Gallery page in HeartlinkWebsiteSeeder

### [Verified] Normalize visual controls in ContentDrafts::save(), skip empty Hero on publish, and make HeroSectionForm optional
- **Commit:** `7e7fbad`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - fix: normalize visual controls in ContentDrafts::save(), skip empty Hero on publish, and make HeroSectionForm optional

### [Verified] Remove tenant middleware from livewire temporary_file_upload
- **Commit:** `fb62e1b`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Architecture & Security
- **Description:**
  - fix: remove tenant middleware from livewire temporary_file_upload

### [Verified] Validate TipTap doc arrays cleanly in BlockSchema for Live Preview
- **Commit:** `b8677ca`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - fix: validate TipTap doc arrays cleanly in BlockSchema for Live Preview

### [Verified] Coerce null to empty default for non-nullable Settings properties in fill()
- **Commit:** `8e8fcde`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Platform Infrastructure
- **Description:**
  - fix: coerce null to empty default for non-nullable Settings properties in fill()

### [Verified] Unwrap BackedEnum values in DraftMedia::stage() to prevent 422 on WebsiteSettings save
- **Commit:** `a1d4f17`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Platform Infrastructure
- **Description:**
  - fix: unwrap BackedEnum values in DraftMedia::stage() to prevent 422 on WebsiteSettings save

### [Verified] Add missing lang/en translations (http.statuses) and publish Livewire assets
- **Commit:** `9033b8a`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Platform Infrastructure
- **Description:**
  - fix: add missing lang/en translations (http.statuses) and publish Livewire assets

### [Verified] Show CMS Admin header button only when authenticated (remove guest Login button)
- **Commit:** `62acffe`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - fix: show CMS Admin header button only when authenticated (remove guest Login button)

### [Verified] Default reusable_header_id and reusable_footer_id to null and handle nullable selection
- **Commit:** `a6db82d`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - fix: default reusable_header_id and reusable_footer_id to null and handle nullable selection

### [Verified] Include 0 (None/Default) option for reusable_header_id and reusable_footer_id
- **Commit:** `1143744`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & UI
- **Description:**
  - fix: include 0 (None/Default) option for reusable_header_id and reusable_footer_id

---

## [2026-12-25]

### [Verified] Polish header layout, shadows, card font sharpness, and dynamic Login/CMS Admin button
- **Commit:** `19aaee4`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Theme & UI
- **Description:**
  - fix: polish header layout, shadows, card font sharpness, and dynamic Login/CMS Admin button

### [Verified] Enable BlockTypeResource discovery and sidebar navigation
- **Commit:** `87ab2ce`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Content Management
- **Description:**
  - fix: enable BlockTypeResource discovery and sidebar navigation

### [Verified] Apply ThemeService, palette hooks, and IntegrationServiceProviders without Tenant module
- **Commit:** `97064af`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Theme & UI
- **Description:**
  - fix: apply ThemeService, palette hooks, and IntegrationServiceProviders without Tenant module

### [Verified] Render high_contrast_text and enhanced_glass as Toggles and prune unused root files
- **Commit:** `077d071`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Theme & UI
- **Description:**
  - fix: render high_contrast_text and enhanced_glass as Toggles and prune unused root files

### [Verified] Copy missing root configs, vendor views, js/css, and public assets from insure360
- **Commit:** `2f7fa0a`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Theme & UI
- **Description:**
  - chore: copy missing root configs, vendor views, js/css, and public assets from insure360

### [Verified] Fallback login heading when cms::labels.login.cms missing
- **Commit:** `3055b67`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Platform Infrastructure
- **Description:**
  - fix: fallback login heading when cms::labels.login.cms missing

### [Verified] Remove AuthenticateSession from AdminPanelProvider to fix Livewire 500 and session logout
- **Commit:** `61080cb`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Theme & UI
- **Description:**
  - fix: remove AuthenticateSession from AdminPanelProvider to fix Livewire 500 and session logout

### [Verified] Remove remaining tenant guard refs, align CSS, hide home title and security clutter
- **Commit:** `65a25dd`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Theme & UI
- **Description:**
  - fix: remove remaining tenant guard refs, align CSS, hide home title and security clutter

### [Verified] Apply PanelDefaults viteTheme and theme styling to AdminPanelProvider
- **Commit:** `7ec4355`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Theme & UI
- **Description:**
  - Apply PanelDefaults viteTheme and theme styling to AdminPanelProvider

### [Verified] Configure modular Vite loader, PostCSS, Tailwind, and public assets
- **Commit:** `cd523a2`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Theme & UI
- **Description:**
  - Configure modular Vite loader, PostCSS, Tailwind, and public assets

### [Verified] Load module translations in register() and enable SpatieTranslatablePlugin
- **Commit:** `e3ce7c4`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Platform Infrastructure
- **Description:**
  - Load module translations in register() and enable SpatieTranslatablePlugin

### [Verified] Replace Tenant ModuleManager with Base ModuleAccess
- **Commit:** `9161677`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Architecture & Security
- **Description:**
  - Replace Tenant ModuleManager with Base ModuleAccess

### [Verified] Bind FeatureAccess for single-DB modules
- **Commit:** `c4488c5`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Database & Storage
- **Description:**
  - Bind FeatureAccess for single-DB modules

### [Verified] Remove TenantContext from ActorBoundary
- **Commit:** `2be40a4`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Architecture & Security
- **Description:**
  - Remove TenantContext from ActorBoundary

### [Verified] Use Modules\IAM\Models\CentralUser as auth provider model
- **Commit:** `0dc067a`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Architecture & Security
- **Description:**
  - Use Modules\IAM\Models\CentralUser as auth provider model

### [Verified] Publish Filament assets, fix Blogs category route and cardiac hero labels
- **Commit:** `779715c`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Content Management
- **Description:**
  - Publish Filament assets, fix Blogs category route and cardiac hero labels

### [Verified] Ignore large geography sqlite file
- **Commit:** `6815059`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Database & Storage
- **Description:**
  - Ignore large geography sqlite file

### [Verified] Add Heartlink Cardiac Centre CMS seeder, Vue SPA bundle, and routes
- **Commit:** `8b2f627`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Content Management
- **Description:**
  - Add Heartlink Cardiac Centre CMS seeder, Vue SPA bundle, and routes

### [Verified] Remove tenant dependencies and fix module service providers and AdminPanelProvider
- **Commit:** `4a1de24`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Architecture & Security
- **Description:**
  - Remove tenant dependencies and fix module service providers and AdminPanelProvider

### [Verified] Add Developer and Security modules with Filament dependencies
- **Commit:** `e351caf`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Platform Infrastructure
- **Description:**
  - Add Developer and Security modules with Filament dependencies

### [Verified] Add Base, Filament, CMS, and IAM modules with dependencies
- **Commit:** `e0812e8`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Platform Infrastructure
- **Description:**
  - Add Base, Filament, CMS, and IAM modules with dependencies

### [Verified] Initial Laravel installation
- **Commit:** `4e1641d`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Platform Infrastructure
- **Description:**
  - Initial Laravel installation

---
