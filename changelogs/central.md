# Platform & Infrastructure Changelog

All notable platform, authorization, database, and UI infrastructure updates for administrators are documented in this file.

---

## [2026-12-26]

### [Verified] Tenant-free Platform Settings, PanelMedia signed URLs & SQLite concurrency
- **Commit:** `8651b9f`, `525a3b7`, `c1e1437`, `93f03ae`, `5b53269`, `671b198`, `128ce88`, `fe6e986`, `f5b3e48`, `3596430`, `8cf5fdd`, `469096d`, `3a205a5`, `5b11448`, `dca4b54`, `784123c`, `015f7e5`, `d724b00`, `4917bef`, `60f1f64`
- **Status:** Verified – Fresh `migrate:fresh --seed`, Shield sync & browser checks
- **Verified At:** 2026-12-26 12:20:00
- **Category:** Platform Infrastructure
- **Description:**
  - Ported `PlatformSettings` (`Branding`, `Color Palette`, `Look & Feel`, `Localization`) into `Modules/Filament` without multi-tenancy, wired `PanelMedia` temporary signed URLs for `local` disk branding assets, and used `WebsiteSettings->title` as the admin panel brand name.
  - Enabled SQLite `WAL` journal mode, `busy_timeout=5000`, `IMMEDIATE` transaction mode, and file cache driver so concurrent media and rate-limiter requests never hit `database is locked`.
  - Added `has_reels` (`pages`) migration and `pagination_mode` setting for blog feeds.

---

## [2026-12-25]

### [Verified] Single-DB CMS modular architecture & session/auth stabilization
- **Commit:** `e8f4b5d` through `4e1641d` (36 foundation & CMS stabilization commits)
- **Status:** Verified – Full panel, Shield permission & public SPA verification
- **Verified At:** 2026-12-25 21:08:00
- **Category:** Architecture & Security
- **Description:**
  - Bootstrapped the standalone single-DB CMS from Laravel installation with `Base`, `Filament`, `CMS`, `IAM`, `Developer`, and `Security` modules.
  - Replaced tenant guards and `ModuleManager` bindings with `CentralUser` (`web` guard), `ModuleAccess`, `FeatureAccess`, and `AdminPanelProvider` (`ThemeService`, `IntegrationServiceProvider`s, Shield permissions).
  - Stabilized Livewire asset publishing, private media routing, draft/publish transactions, and localized datetime formatting.
