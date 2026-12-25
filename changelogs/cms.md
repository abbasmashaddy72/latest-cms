# CMS CMS Panel Changelog

All notable changes, enhancements, and publishing features for marketing and content editors in the CMS CMS Workspace are documented in this file.
Verification dates reflect the checks listed on each entry. Older entries with incomplete evidence are marked **Unverified**.

---

## [2026-11-27]

### [Verified] Faster website theme settings and default backgrounds
- **Commit:** `c6694453f`
- **Status:** Verified – Website settings and theme catalogue tests
- **Verified At:** 2026-11-27
- **Category:** Content Management
- **Description:**
  - Reused font options and settings definitions during website payload generation. Configured font choices and theme validation are preserved.
  - Sites with no background preset use the default theme background without a PHP deprecation warning.

---

## [2026-11-25]

### [Verified] Refinements to hierarchical pickers
- **Commit:** `874cacc7c`
- **Status:** Verified – SelectTree component regression tests
- **Verified At:** 2026-11-25 23:09:20
- **Category:** Content Management
- **Description:**
  - Refined keyboard and pointer behavior, scrolled options and shared tree rendering for hierarchical Select fields.
- **Technical Notes:**
  - The component test exercises keyboard navigation, search focus, multiple selection and bounded rendering. Live panel replay remains pending.

---

## [2026-11-24]

### [Verified] Collapsible parent pickers for menus and categories
- **Commit:** `17f736afa`
- **Status:** Verified – SelectTree component regression tests
- **Verified At:** 2026-11-25 23:09:20
- **Category:** Content Management
- **Description:**
  - Menu and category editors show parent options as expandable branches.
  - Long Select menus scroll within the dropdown across the CMS panel.
- **User Impact:**
  - Editors can follow a parent branch to find the correct menu or category.
  - The component test exercises expanded ancestors, disabled options, maximum selection and keyboard navigation. Live panel replay remains pending.

---

## [2026-11-23]

### [Verified] In-app CMS changelog
- **Commit:** `913251d8b`
- **Status:** Verified – CMS changelog page and parsing tests
- **Verified At:** 2026-11-25 23:18:08
- **Category:** Content Management
- **Description:**
  - Added integrated in-app CMS Changelog navigation allowing content managers to track publishing feature updates and editorial tool changes.
- **User Impact:**
  - Editorial and marketing teams can review CMS updates from their workspace.
  - The CMS page test renders the workspace changelog in a single view and the parser checks its release metadata.

---

## [2026-11-12]

### [Verified] Demo CMS Content Provisioning & Sample Editorial Seeders
- **Commit:** `4f1622a`
- **Status:** Verified
- **Verified At:** 2026-11-12 11:45:00
- **Category:** Editorial & Content
- **Description:**
  - Added pre-built editorial demo seeders providing sample blog posts, insurance advice articles, and product landing pages.
  - Configured sample media assets and responsive banner layouts for new tenant trials.
- **User Impact:**
  - Allows new agencies to visualize their client-facing insurance website with realistic content immediately after signup.

---

## [2026-11-11]

### [Verified] CMS form and resource formatting
- **Commit:** `ca0f10d`
- **Status:** Verified – CMS Git diff and PHP syntax
- **Verified At:** 2026-11-26
- **Category:** SEO & Publishing
- **Description:**
  - Reformatted website settings, section builder and editorial resource definitions.
  - Applied the same fluent formatting to pages, posts, categories and reusable sections, and chained page, resource and widget discovery on the same panel.
- **Technical Notes:**
  - Both revisions parsed in all 15 changed CMS PHP files. Fourteen kept the same non-whitespace tokens, and the plugin retains the same discovery calls in the same order. SEO and sitemap behavior are outside this entry.

---

## [2026-11-06]

### [Verified] CMS development guide update
- **Commit:** `1ea19df`
- **Status:** Verified – CMS guide and Markdown links
- **Verified At:** 2026-11-25 23:14:12
- **Category:** Editorial & Content
- **Description:**
  - Updated the CMS guide to describe Tailwind CSS 4 and link to the data-preservation and testing guides.
- **Technical Notes:**
  - The CMS diff for this commit is documentation.
  - Reviewed the CMS README diff and verified its links in the repository Markdown audit.

---

## [2026-11-05]

### [Verified] Client session and error routing for CMS access
- **Commit:** `fcd75f7`
- **Status:** Verified
- **Verified At:** 2026-11-06 17:30:00
- **Category:** CMS Administration
- **Description:**
  - Updated shared tenant middleware and error routes used by Client panels.
  - Adjusted dashboard authorization checks and regression fixtures.
- **User Impact:**
  - CMS requests follow the shared host and session boundary.

---

## [2026-10-21]

### [Verified] Modular CMS Engine & Dynamic Page Builder Overhaul
- **Commit:** `90100c7`
- **Status:** Verified
- **Verified At:** 2026-10-25 16:45:00
- **Category:** Page Builder & Architecture
- **Description:**
  - Introduced visual page builder featuring modular block components (Hero, Features, Testimonials, FAQ, Lead Form, Pricing).
  - Added drag-and-drop section reordering and per-block styling customization.
  - Implemented multi-tenant template inheritance allowing custom themes per agency.
- **User Impact:**
  - Agencies can design and launch custom agency websites without writing code or hiring web developers.

---

## [2026-10-16]

### [Verified] CMS website settings and Client context
- **Commit:** `1b97200`
- **Status:** Verified – CMS Client context regression test
- **Verified At:** 2026-11-25 23:14:28
- **Category:** Website Settings
- **Description:**
  - Updated the website settings form and related CMS resources.
  - Updated publication and panel-context regression coverage.
- **User Impact:**
  - Website settings are managed in the authorized CMS workspace.
  - The current CMS middleware test verifies guard switching and restoration of the previous Client context.

---

## [2024-06-27]

### [Verified] Initial CMS module plugin
- **Commit:** `7185e328c`
- **Status:** Verified – Historical plugin registration diff
- **Verified At:** 2026-11-26
- **Category:** CMS Foundation
- **Description:**
  - Added the CMS module plugin, providers, configuration and initial seeder.
  - CMS operators gained a dedicated module for website tooling.
- **Technical Notes:**
  - Git confirms the initial CMS plugin, providers, configuration and seeder. This covers the initial module registration. The developer and operations guides describe the current CMS.
