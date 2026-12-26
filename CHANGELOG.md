# Website & CMS Changelog

A clear summary of all features, design improvements, and fixes delivered for Heartlink Cardiac Centre.

---

## [2026-12-26]

### [Verified] Add agent rule and git post-commit hook to auto-sync CHANGELOG.md
- **Commit:** `749af9a`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Add agent rule and git post-commit hook to auto-sync CHANGELOG.md.
- **User Impact:**
  - Improves website experience, design consistency, and reliability.

### [Verified] Modern typography pairing (Plus Jakarta Sans & DM Sans)
- **Commit:** `6c91673`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Configured Plus Jakarta Sans for headings (700) and DM Sans for body copy (400, 16px, 1.65 line height) directly in the Heartlink seeder so fresh migrations preserve the typography.
- **User Impact:**
  - Crisp, editorial readability across clinic pages, service cards, and health articles.

### [Verified] Client-friendly changelog descriptions
- **Commit:** `b9a7c54`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Documentation
- **Description:**
  - Rewrote all changelog entries in plain, client-friendly language explaining each feature and its impact for visitors and editors.
- **User Impact:**
  - Clients and editors can easily understand every update in the admin Changelog screen.

### [Verified] Complete project changelog history
- **Commit:** `5f159b7`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Documentation
- **Description:**
  - Added all repository updates to the single changelog view so clients and editors can track every improvement in one place.
- **User Impact:**
  - Full transparency into every feature and fix delivered across the website and admin workspace.

### [Verified] Single unified changelog file
- **Commit:** `aad0b8f`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Documentation
- **Description:**
  - Consolidated separate changelog files into one unified changelog for the entire website.
- **User Impact:**
  - Easier for editors and administrators to review all updates from a single screen.

### [Verified] Updated release history notes
- **Commit:** `74f0ca8`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Documentation
- **Description:**
  - Refreshed the release notes with recent website, blog, theme, and performance improvements.
- **User Impact:**
  - Keeps the in-app changelog up to date with the latest features.

### [Verified] Flexible blog pagination & styled Next/Previous buttons
- **Commit:** `8651b9f`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Added a setting in Website Settings (Navigation tab) to switch between automatic scroll loading and Next/Previous buttons on blog pages, with redesigned Next and Previous buttons.
- **User Impact:**
  - Site owners can choose how visitors browse articles, with cleaner navigation buttons when paged mode is active.

### [Verified] Latest-first blog article sorting
- **Commit:** `525a3b7`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Corrected the publication date sorting so the newest articles always appear at the top of the blog feed.
- **User Impact:**
  - Visitors see the most recent health articles first.

### [Verified] Fixed Blogs page loading
- **Commit:** `c1e1437`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Resolved a page loading issue on the main Blogs page so articles load reliably.
- **User Impact:**
  - Ensures the Blogs page opens smoothly for all visitors.

### [Verified] Dedicated /blogs feed, mobile Shorts view & 8 unique article covers
- **Commit:** `93f03ae`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Added a dedicated /blogs page with automatic on-scroll loading, a Mobile Shorts/Reels swipe mode option on pages, 8 unique medical cover images for blog posts, and cleaner doctor profile cards.
- **User Impact:**
  - Visitors get a modern Instagram/Shorts-style reading experience on mobile and unique cover art for every blog post.

### [Verified] Matched light and dark mode logo proportions
- **Commit:** `5b53269`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Trimmed extra transparent spacing around both the light and dark logos so they match cleanly in size.
- **User Impact:**
  - The clinic logo looks sharp and consistent whether viewed in light mode, dark mode, or the footer.

### [Verified] Fixed blog cover images and category article cards
- **Commit:** `671b198`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Ensured blog post cover images, short summaries, and category badges display properly on both article pages and category listings.
- **User Impact:**
  - Articles are easier to scan and visually engaging across the blog.

### [Verified] Heartlink Cardiology signature theme matching clinic logo
- **Commit:** `128ce88`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Configured the default Cardiology glass theme with deep navy and crimson colors matched to the Heartlink Cardiac Centre logo.
- **User Impact:**
  - Gives the website a cohesive brand identity straight out of the box.

### [Verified] Full-width blog articles, doctor profile pages & smoother animations
- **Commit:** `fe6e986`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Widened blog article layouts with clean formatted headings and lists, added dedicated profile pages for Dr. Shabbir Ali Shaik and Dr. Ateeq Ur Rehman, and smoothed scroll animations.
- **User Impact:**
  - Articles are comfortable to read and patients can view full specialist profiles, qualifications, and clinic hours.

### [Verified] Reliable scroll-reveal visibility across all sections
- **Commit:** `f5b3e48`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Fixed a styling rule so sections and cards always become fully visible as visitors scroll down the page.
- **User Impact:**
  - Guarantees smooth, reliable section animations across every browser.

### [Verified] Per-section animation controls & staggered card reveals
- **Commit:** `3596430`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Added controls on each page section to customize scroll animation style and speed, plus staggered card entrances and new Techwind-inspired themes and gradients.
- **User Impact:**
  - Editors can tailor how each section animates into view and choose from an expanded gallery of modern visual presets.

### [Verified] Readable labels for new theme presets
- **Commit:** `8cf5fdd`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Added clear display names for Cardiology, Emerald Glass, Obsidian Teal, Rose Quartz, and Techwind Indigo themes.
- **User Impact:**
  - Makes selecting themes in Website Settings clear and intuitive.

### [Verified] Refined liquid glass UI, scroll animations & dark-mode contrast
- **Commit:** `469096d`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Improved iOS-style frosted glass cards, fixed contrast across accordions, tabs, and map links in dark mode, locked header height across theme switches, and added new gradients.
- **User Impact:**
  - Delivers crisp readability in both light and dark modes with zero header jumping when toggling themes.

### [Verified] Admin panel brand logo display fix
- **Commit:** `3a205a5`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Platform & Branding
- **Description:**
  - Secured and fixed the clinic logo URLs in the admin panel top bar.
- **User Impact:**
  - Administrators see the Heartlink logo cleanly in the dashboard header.

### [Verified] Mobile menu contrast, header/footer styles & cleaner settings
- **Commit:** `5b11448`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Improved mobile navigation menu contrast, refined clear/colored headers and dual-tone/regular footers, and removed unused reusable header/footer selectors.
- **User Impact:**
  - Cleaner settings workspace and better readability on mobile menus.

### [Verified] Separate light & dark website logos and streamlined settings
- **Commit:** `dca4b54`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Added a dedicated Dark Mode Logo upload in Website Settings, removed redundant General and Advanced tabs, and synced the admin brand name with Website Settings.
- **User Impact:**
  - Allows clinics to display a light logo on white headers and a white logo on dark headers and footers.

### [Verified] Faster concurrent image loading
- **Commit:** `784123c`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Performance & Reliability
- **Description:**
  - Improved database transaction handling and file caching so multiple images load together without delays or server errors.
- **User Impact:**
  - Pages with many service and blog photos load reliably on the first visit.

### [Verified] Database speed & Platform Settings access fix
- **Commit:** `015f7e5`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Performance & Reliability
- **Description:**
  - Enabled high-concurrency database mode and fixed admin permissions for Platform Settings.
- **User Impact:**
  - Ensures smooth access to branding and localization settings.

### [Verified] Complete Services listing & balanced page header spacing
- **Commit:** `d724b00`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Updated the Services page to display all 8 cardiac treatments and tightened extra spacing below page titles.
- **User Impact:**
  - Patients can browse every available procedure on one page with a cleaner layout.

### [Verified] Service photos without icons & doctor portrait cards
- **Commit:** `4917bef`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Removed overlapping icons from service cards that already have photos and switched doctor cards to display portrait photos beside their bios.
- **User Impact:**
  - Gives services and specialist profiles a clean, modern medical presentation.

### [Verified] Platform Settings workspace & automatic Heartlink image seeding
- **Commit:** `60f1f64`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Platform & Branding
- **Description:**
  - Added Platform Settings (Branding, Color Palette, Look & Feel, Localization) and configured the setup seeder to automatically upload clinic logos, doctor photos, and service images.
- **User Impact:**
  - Fresh installations come ready with all visual assets and branding controls.

### [Verified] Reliable page publishing & clean CMS labels
- **Commit:** `e8f4b5d`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Made draft saving and publishing run as one safe step, added missing Website Settings labels, and removed legacy placeholder text.
- **User Impact:**
  - Editors can save drafts and publish page updates reliably without errors.

### [Verified] Logo sizing controls, dual footers, map options & home Hero
- **Commit:** `453e0f8`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Added width/height logo sizing, primary and secondary footer menus, OpenStreetMap/Google Maps selection, formatted publish dates, and a dedicated Hero banner on the homepage.
- **User Impact:**
  - Gives site owners complete control over footer links, logo proportions, and clinic location maps.

### [Verified] Homepage editing without requiring a URL slug
- **Commit:** `cf294c0`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Updated page validation so the homepage can be edited and saved without manually entering a URL slug.
- **User Impact:**
  - Prevents validation errors when updating homepage content.

### [Verified] Updated Gallery section icons
- **Commit:** `566307d`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Updated facility cards on the Gallery page to use valid clinic icons.
- **User Impact:**
  - Ensures icons render properly on the Gallery page.

### [Verified] Standardized Gallery card icons in seeder
- **Commit:** `3a429f3`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Replaced unsupported icon names on the Gallery page during initial setup.
- **User Impact:**
  - Keeps seeded pages error-free.

### [Verified] Live Preview & Hero section publishing improvements
- **Commit:** `7e7fbad`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Improved Live Preview handling for page visual controls and made the Hero section optional on inner pages.
- **User Impact:**
  - Editors can preview changes smoothly before publishing.

### [Verified] Fixed image uploads in Website Settings
- **Commit:** `fb62e1b`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Removed legacy upload middleware that blocked temporary image uploads in the admin panel.
- **User Impact:**
  - Image uploads for logos, services, and doctors work seamlessly.

### [Verified] Live Preview rich-text compatibility
- **Commit:** `b8677ca`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Content Management
- **Description:**
  - Fixed rich-text formatting checks when rendering unsaved page previews.
- **User Impact:**
  - Live Preview displays formatted paragraphs and lists accurately.

### [Verified] Safe defaults for empty settings fields
- **Commit:** `8e8fcde`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Platform & Branding
- **Description:**
  - Ensured optional text settings default cleanly instead of causing save errors when left blank.
- **User Impact:**
  - Prevents unexpected errors when saving partial settings.

### [Verified] Fixed Website Settings save error on dropdown selections
- **Commit:** `a1d4f17`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Platform & Branding
- **Description:**
  - Resolved a validation issue when saving dropdown options in Website Settings.
- **User Impact:**
  - All Website Settings tabs save cleanly.

### [Verified] HTTP status labels & Livewire admin scripts
- **Commit:** `9033b8a`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Platform & Branding
- **Description:**
  - Published admin UI assets and added readable status messages.
- **User Impact:**
  - Keeps admin interactions responsive and clear.

### [Verified] Clean public header without guest Login button
- **Commit:** `62acffe`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Hid the Login button for public visitors while showing the CMS Admin shortcut when signed in.
- **User Impact:**
  - Keeps the public clinic website focused on patient appointments.

### [Verified] Default header and footer layout handling
- **Commit:** `a6db82d`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Handled empty header and footer section selections cleanly with sensible defaults.
- **User Impact:**
  - Avoids validation errors when saving header or footer settings.

### [Verified] Default option for header and footer selectors
- **Commit:** `1143744`
- **Status:** Verified
- **Verified At:** 2026-12-26
- **Category:** Theme & Design
- **Description:**
  - Added a clear None/Default option to header and footer layout selectors.
- **User Impact:**
  - Makes layout configuration straightforward.

---

## [2026-12-25]

### [Verified] Refined header alignment, shadows & card typography
- **Commit:** `19aaee4`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Theme & Design
- **Description:**
  - Aligned navigation items onto a single clean row, softened card shadows, and sharpened card text rendering.
- **User Impact:**
  - Delivers a crisp, balanced desktop header and readable treatment cards.

### [Verified] Block Types management in admin sidebar
- **Commit:** `87ab2ce`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Content Management
- **Description:**
  - Enabled Block Types in the CMS sidebar so administrators can manage reusable content block definitions.
- **User Impact:**
  - Full visibility into all 21 content block types.

### [Verified] Admin panel color palette & theme integration
- **Commit:** `97064af`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Theme & Design
- **Description:**
  - Wired admin theme styling and color palettes directly into the single-site panel.
- **User Impact:**
  - Consistent admin look and feel.

### [Verified] Toggle switches for glass effects & dark-mode readability
- **Commit:** `077d071`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Theme & Design
- **Description:**
  - Updated Enhanced Glass and Dark-Mode Readability settings to clean on/off toggles.
- **User Impact:**
  - Simpler controls for visual accessibility.

### [Verified] Core application configuration & public assets
- **Commit:** `2f7fa0a`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Platform & Branding
- **Description:**
  - Added required configuration files, language packs, favicon, and hero background assets.
- **User Impact:**
  - Ensures all baseline assets and translations are available.

### [Verified] Admin login screen heading fix
- **Commit:** `3055b67`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Security & Access
- **Description:**
  - Added a clean fallback heading on the admin login screen.
- **User Impact:**
  - Clean sign-in experience for staff.

### [Verified] Stable admin login sessions
- **Commit:** `61080cb`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Security & Access
- **Description:**
  - Resolved session expiration issues that caused unexpected logouts after signing in.
- **User Impact:**
  - Administrators stay signed in smoothly while editing content.

### [Verified] Single-site authentication & clean homepage header
- **Commit:** `65a25dd`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Security & Access
- **Description:**
  - Standardized admin authentication, hid the redundant Home title on the front page, and streamlined panel navigation.
- **User Impact:**
  - Cleaner homepage presentation and reliable admin access.

### [Verified] Admin panel Vite theme styling
- **Commit:** `7ec4355`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Theme & Design
- **Description:**
  - Connected the modern admin stylesheet and theme defaults to the CMS panel.
- **User Impact:**
  - Polished admin interface styling.

### [Verified] Frontend asset bundler & Tailwind CSS setup
- **Commit:** `cd523a2`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Platform & Branding
- **Description:**
  - Configured Vite, PostCSS, and Tailwind CSS for fast public and admin builds.
- **User Impact:**
  - Fast page loads and modern styling.

### [Verified] Multi-language module translations
- **Commit:** `e3ce7c4`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Platform & Branding
- **Description:**
  - Enabled module translation loading and translatable content support.
- **User Impact:**
  - Prepares the CMS for multi-language content.

### [Verified] Single-site module access service
- **Commit:** `9161677`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Architecture
- **Description:**
  - Replaced multi-tenant module management with a streamlined single-site access service.
- **User Impact:**
  - Simpler, faster architecture for standalone websites.

### [Verified] Feature access bindings for single database
- **Commit:** `c4488c5`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Architecture
- **Description:**
  - Configured feature permissions to operate cleanly on a single database.
- **User Impact:**
  - Reliable permission checks across all CMS modules.

### [Verified] Streamlined user permission boundary
- **Commit:** `2be40a4`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Security & Access
- **Description:**
  - Simplified actor permission checks for single-site administration.
- **User Impact:**
  - Faster, cleaner authorization.

### [Verified] Standardized admin user model
- **Commit:** `0dc067a`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Security & Access
- **Description:**
  - Configured central user accounts for admin authentication and role management.
- **User Impact:**
  - Unified user and role administration.

### [Verified] Published admin assets & cardiac hero labels
- **Commit:** `779715c`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Content Management
- **Description:**
  - Published Filament UI assets, enabled blog category pages, and tailored Hero labels for Heartlink Cardiac Centre.
- **User Impact:**
  - Brings together the public blog routes and cardiac clinic branding.

### [Verified] Excluded oversized geography database from repository
- **Commit:** `6815059`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Platform & Branding
- **Description:**
  - Ignored the large static geography file to keep repository sync fast.
- **User Impact:**
  - Keeps backups and deployments lightweight.

### [Verified] Heartlink Cardiac Centre content, Vue frontend & routes
- **Commit:** `8b2f627`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Content Management
- **Description:**
  - Added the Heartlink Cardiac Centre content seeder (services, doctors, blog posts, contact form, menus) and the interactive Vue website frontend.
- **User Impact:**
  - Launches the complete database-driven cardiology website.

### [Verified] Removed multi-tenancy dependencies
- **Commit:** `4a1de24`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Architecture
- **Description:**
  - Removed multi-tenant dependencies from module service providers and the admin panel.
- **User Impact:**
  - Dedicated single-site CMS codebase.

### [Verified] Added Developer & Security modules
- **Commit:** `e351caf`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Architecture
- **Description:**
  - Integrated engineering diagnostics and security modules into the CMS.
- **User Impact:**
  - Provides built-in system health and security visibility.

### [Verified] Added Base, Filament, CMS & IAM modules
- **Commit:** `e0812e8`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Architecture
- **Description:**
  - Integrated the core CMS, user roles, and Filament UI modules.
- **User Impact:**
  - Establishes the reusable modular CMS foundation.

### [Verified] Initial Laravel project setup
- **Commit:** `4e1641d`
- **Status:** Verified
- **Verified At:** 2026-12-25
- **Category:** Architecture
- **Description:**
  - Created the base Laravel application repository.
- **User Impact:**
  - Project starting point.

---
