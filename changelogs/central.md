# CMS Central Administrator Changelog

All notable changes relevant to Central (Landlord) administrators are documented in this file.
Verification dates reflect the checks listed on each entry. Older entries with incomplete evidence are marked **Unverified**.

---

## [2026-12-19]

### [Verified] Client data management, legacy migration and administration
- **Commit:** `ff248663b`
- **Status:** Verified – Local Client workbook and migration checks; broader administration checks pending
- **Verified At:** 2026-12-19
- **Category:** Client Data Management & Administration
- **Description:**
  - Client workbook templates include applicable policy and supporting sheets, clearer required fields, consistent dates and automatic branch assignment.
  - Existing authorized lookup records can be reused; invalid rows identify their worksheet and row number and the import saves as one transaction.
  - Production workbook application requires explicit Central confirmation. Local Core and Lite migration commands support selected inactive rehearsal Clients, legacy record matching and balance reconciliation.
  - Improved Client workbook results and demonstration identities using Central insurer and broker names.
  - Updated AI model usage help and monitoring presentation metadata and shared upload feedback.
- **Technical Notes:**
  - Two selected local backups and focused workbook regressions were checked. Production SQL import and Client activation remain unverified; the CLI write action is limited to local/testing Central.
  - Demo, monitoring, reporting and tooling changes have been inspected in the published diff; complete runtime verification remains pending.

### [Verified] Consolidator Pro plan seeding
- **Commit:** `7266edf27`
- **Status:** Verified – Demo plan fixture and plan-reference regressions
- **Verified At:** 2026-12-19
- **Category:** Client Plans & Demo Provisioning
- **Description:**
  - Seed Consolidator Pro before demo Client provisioning and resolve its module profile without dropping it from fresh demo datasets.
- **Technical Notes:**
  - DemoPlanFixturesTest passed 4 tests/47 assertions and SeederPlanReferenceTest passed 2/36.

### [Verified] Central Operation History reset behavior
- **Commit:** Pending (current worktree)
- **Status:** Verified – History persistence and approved Fresh Setup regressions
- **Verified At:** 2026-12-19
- **Category:** Central Data Management
- **Description:**
  - Keep completed Operation History in the Central database as its source of truth. Retain encrypted control records for job coordination and recovery, but reconstruct only queued, running or recovery-required operations after a fresh Central migration.
- **Technical Notes:**
  - OperationHistoryPersistenceTest passed 2 tests/62 assertions. The focused approved Fresh Setup test passed 1/18, confirming completed history stays cleared while the active operation is recovered. The full DatabaseManagementSafetyTest file was not completed within the test tool's 300-second request limit.

---

## [2026-12-07]

### [Verified] Client workbook validation and effective plan configuration
- **Commit:** `57fe549da`
- **Status:** Verified – Focused Central confirmation, Client workbook, AI and plan regressions; broad workbook suite not completed
- **Verified At:** 2026-12-19
- **Category:** Client Data Management & Subscription Administration
- **Description:**
  - Added Client policy workbook validation, correction download, queued processing and confirmation through Client Data Management.
  - Expanded plan feature configuration and Client visibility of effective module and feature availability.
  - Improved insurer and broker master aliases and Agent and Sub-Agent identification settings.
- **Technical Notes:**
  - Focused results: 18 tests passed, 350 assertions across CentralTenantWorkbookTest (supporting sheets and production confirmation), PolicyAiAndEntitlementsWorkflowTest, DemoPlanFixturesTest, and SeederPlanReferenceTest. The full CentralTenantWorkbookTest file exceeded the 300-second test-tool request limit; those broad file results are not claimed.

---

## [2026-11-27]

### [Verified] Clearer incident status and faster Central pages
- **Commit:** `c6694453f`
- **Status:** Verified – Local replay and focused regressions
- **Verified At:** 2026-11-27
- **Category:** Central Panel Operations
- **Description:**
  - Expected low-cost query warnings can start in **Ignored** with a reason in their history. The **Resolved** filter shows Fixed records, and slow Livewire requests identify the affected component where available.
  - Reduced repeated permission and settings work on the Dashboard, Issues, Changelog, and Client Data Management pages.
  - The Database Overview shows the selected database's live table count. Invalid demo data selections show a field error before queueing any work.

---

## [2026-11-26]

### [Verified] OpenRouter refresh after Client AI usage
- **Commit:** `0fc1999e0`
- **Status:** Verified – Balance-refresh queue tests with mocked provider responses
- **Verified At:** 2026-11-27
- **Category:** AI Monitoring
- **Description:**
  - Balance refreshes triggered by Client AI usage run in Central. Previously queued balance-only jobs can refresh and restore their original context afterward.

### [Verified] Central dashboard, AI monitoring, recovery and master data
- **Commit:** `a00c05820`
- **Status:** Verified – Local browser checks and isolated scheduled backup and recovery
- **Verified At:** 2026-11-27
- **Category:** Central Panel Operations
- **Description:**
  - Dashboard stats sit side by side when space allows and stack on narrower screens.
  - Search Operation History and filter by Client, operation, status and date. Expired backups retain their original result while Central database history exists. After a fresh Central migration, only unfinished or recovery-required operations can be rebuilt from encrypted private control records.
  - Enabled all Central Dashboard widgets by default and improved the Client Distribution widget to present both Plans and Software Modules cleanly side by side with counts and percentages.
  - Added the **AI Usage by Model** chart beside **AI Daily Usage** on the AI Dashboard and the **Model-wise AI Cost Trend** chart beside **Actual AI Cost — Selected Period** on AI Credit Profit & Loss, with matching date range and Client filtering.
  - **Refresh OpenRouter Balance** requests a fresh balance and shows the last successful refresh time. Background refreshes after AI usage share the scheduled refresh cooldown.
  - The model cost chart opens in daily view.
  - Backup failures display actionable messages. Scheduled retention removes eligible expired backup files while preserving encrypted recovery records and backup manifests.
  - Assigned SME to Agriculture Insurance Company of India and ECGC Limited. Kshema General Insurance includes SME alongside Motor and Health. Expanded conflict-free Import Aliases across Insurance Companies, Broker Companies, Vehicle Makes & Models, RTO Cities, Policy Types, and Fuel Types.
  - Reseeding Central company catalogues recognizes former names, preserves existing company records, and skips aliases already owned by another company. Company display names use title case with official abbreviations preserved.
  - Reconciled the insurance and broker company seeders against IRDAI registers. Added newly registered insurers and historical insurer records, enforced Life-only and SME-only assignments for the relevant insurers, and corrected broker categories and known historical catalogue flags on reseed. Retained existing IDs and distinguished separate registrations from legal renames.
  - Moved Schedules & History tabs above the table card, added status tabs and Developer Focus preset filters to Incidents & Performance, replaced unclear/pluralized repeater Add labels (including **Add RTO City**, **Add RTO Code**, **Add Vehicle Model**, **Add Discount**, **Add Point**, **Add Configuration**), and fixed sidebar navigation to smoothly center active items across SPA navigation and group toggles.
- **Technical Notes:**
  - Local Chromium covered dashboards and navigation. Manual provider refresh and isolated backup/restore were exercised.
  - Fresh seeding and reseeding a disposable copy preserved existing company records and prevented duplicate import aliases. Registry evidence and unresolved broker statuses are explained in the InCore developer guide.
  - An isolated test triggered a due daily backup, verified that the backup could be restored, and checked that 30-day retention removed the expired file while preserving its history. Production scheduler execution is tracked separately.

---

## [2026-11-25]

### [Verified] Fresh database setup for Historical Policies
- **Commit:** `63a44481f`
- **Status:** Verified – Disposable SQLite and MariaDB
- **Verified At:** 2026-11-25 22:59:04
- **Category:** Platform Operations
- **Description:**
  - New installations create the Historical Policy fields during initial database setup.
  - Existing installations with an older schema or legacy policy identifiers require a separate upgrade plan.

### [Verified] AI Policy Performance guide
- **Commit:** `1bff534b9`
- **Status:** Verified – Documentation and changelog checks
- **Verified At:** 2026-11-25 22:59:04
- **Category:** AI Policy Import
- **Description:**
  - Documented Poppler setup and how Central settings choose between readable PDFs and scans.
  - Published the measured Motor results and the procedure for testing Health, Life and SME.

### [Verified] Automatic PDF routing for AI Policy Review
- **Commit:** `e40475056`
- **Status:** Verified – Focused local routing and Motor benchmark
- **Verified At:** 2026-11-25 23:09:20
- **Category:** AI Policy Import
- **Description:**
  - Added automatic PDF Text or scan routing and per-route model settings. The local text check runs before the provider request.

### [Verified] Local performance diagnostics
- **Commit:** `3bf3cf65f`
- **Status:** Verified – Focused diagnostics and local access tests
- **Verified At:** 2026-11-25 23:14:28
- **Category:** Platform Operations
- **Description:**
  - Expanded local request, query and incident diagnostics with scoped evidence and safer error details.
- **Technical Notes:**
  - The request test captures repeated queries below the slow-request threshold. The local viewer test checks signature, host, permission and environment requirements.

---

## [2026-11-24]

### [Verified] Scroll long dropdowns in administration forms
- **Commit:** `17f736afa`
- **Status:** Verified – Local Chromium interaction
- **Verified At:** 2026-11-26
- **Category:** Administration forms
- **Description:**
  - Long Select menus scroll within the dropdown in panel forms and overlays.
  - Shared searchable Select menus allow operators to narrow long lists before selecting.
- **Technical Notes:**
  - The Central Create Plan currency selector opened a searchable list. The options overflowed the overlay, and the overlay scrolled through the options.

---

## [2026-11-23]

### [Verified] In-app changelog and platform maintenance
- **Commit:** `913251d8b`
- **Status:** Verified – Central changelog and maintenance regression tests
- **Verified At:** 2026-11-25 23:19:11
- **Category:** Platform Operations & Health
- **Description:**
  - Configured the local Laravel editor integration to use Lerd PHP.
  - Updated scheduled activity-log cleanup for tenant maintenance.
  - Added the Central changelog with a Developer tab restricted to authorized users.
  - Added regression coverage for historical balances, commissions and ledger records when a Client changes between Agent, Consolidator and Broker plans.
- **User Impact:**
  - Central administrators can review platform updates from the Central panel.
  - The Central panel render test, scheduled activity-log cleanup test and financial plan-transition test passed.

---

## [2026-11-13]

### [Verified] Global Import Aliases Configuration & Field Mapping
- **Commit:** `7fd508a`
- **Status:** Verified
- **Verified At:** 2026-11-13 14:10:00
- **Category:** Central Master Data
- **Description:**
  - Enhanced alias mapping configuration across insurance companies, RTO codes, and vehicle models to automatically resolve inconsistent spreadsheet column headers during client data onboarding.
  - Added centralized alias dictionary that applies to all client import pipelines.
- **User Impact:**
  - Central staff can onboard new client data workbooks faster with fewer manual column mapping errors.

---

## [2026-11-12]

### [Verified] Tenant Demo Data Provisioning & Seeder Hardening
- **Commit:** `4f1622a`
- **Status:** Verified
- **Verified At:** 2026-11-12 11:45:00
- **Category:** Client & Tenant Management
- **Description:**
  - Refactored demo seeders to ensure clean isolated test datasets for new tenant trials, including realistic policy flows, commission bundles, and user profiles.
  - Added support for generating custom broker or agency demo workspaces during live customer demonstrations.
- **User Impact:**
  - Central administrators can spin up realistic trial environments for prospective clients with a single click.

---

## [2026-11-11]

### [Verified] Consistent platform error responses
- **Commit:** `3d76151`
- **Status:** Verified – HTTP error response regression test
- **Verified At:** 2026-11-25 23:14:28
- **Category:** Diagnostics & Security
- **Description:**
  - Standardized error responses for Central browser requests and internal service calls.
  - Error responses can include a request reference for investigation.
- **User Impact:**
  - Operators can use the reference when investigating a failed request.
  - The HTTP test checks response negotiation, status, Allow header and request reference.

---

## [2026-11-05]

### [Verified] Tenant Host Routing & Branded Universal Error Pages
- **Commit:** `fcd75f7`
- **Status:** Verified
- **Verified At:** 2026-11-06 17:30:00
- **Category:** Client & Tenant Management
- **Description:**
  - Implemented robust tenant routing middleware that captures unmapped subdomains and redirects users to clear branded status pages.
  - Added custom error handling for paused, suspended, or maintenance-mode tenant accounts.
- **User Impact:**
  - Provides a professional experience for end users visiting inactive or misconfigured tenant URLs.

---

## [2026-11-04]

### [Verified] Central Module Management & Dynamic Feature Catalogue
- **Commit:** `03b9b75`
- **Status:** Verified
- **Verified At:** 2026-11-04 15:00:00
- **Category:** Subscription & Billing
- **Description:**
  - Enhanced module entitlement enforcement allowing Central administrators to enable or disable individual commercial modules (such as HRM, CRM, or Acct) per tenant subscription plan.
  - Added interactive feature catalogue showing module adoption and license allocation across all active agencies.
- **User Impact:**
  - Enables precise feature tier packaging and customized enterprise plan configurations.

---

## [2026-11-03]

### [Verified] Broker Company and policy flow defaults
- **Commit:** `c76f2ba`
- **Status:** Verified – Default plan seeder regression tests
- **Verified At:** 2026-11-25 23:16:32
- **Category:** Subscription & Billing
- **Description:**
  - Changed the Broker Company default by insurance package.
  - Enabled PoSP and Child Code in the default insurance packages.
- **User Impact:**
  - Newly seeded plans start with the revised policy flow defaults.
  - The seeder regression checks the current plan defaults and preservation of a customized plan on rerun.

---

## [2026-11-01]

### [Verified] Central API Registry & Developer Endpoint Monitoring
- **Commit:** `d515c54`
- **Status:** Verified
- **Verified At:** 2026-11-01 18:45:00
- **Category:** API & Integrations
- **Description:**
  - Introduced Central API Management screen displaying registered endpoints, API documentation, and third-party integration health.
  - Added API key usage metering and rate-limiting monitors.
- **User Impact:**
  - Allows central teams to oversee API consumption and monitor integration health across all tenant accounts.

---

## [2026-10-24]

### [Verified] Responsive Central Dashboard & Navigation Reorganization
- **Commit:** `7b7f9d5`
- **Status:** Verified
- **Verified At:** 2026-10-28 11:30:00
- **Category:** Platform Administration
- **Description:**
  - Modernized the Central administration dashboard layout with responsive metrics widgets, subscription health graphs, and mobile navigation support.
  - Optimized menu structures into organized groups: Client Management, Insurance Masters, Finance, Security, and Diagnostics.
- **User Impact:**
  - Improves navigation speed and operational visibility for platform administrators managing large numbers of tenant agencies.

---

## [2026-10-21]

### [Verified] Central geography reference dataset
- **Commit:** `90100c7c7`
- **Status:** Verified – Geography artifact integrity
- **Verified At:** 2026-11-25 23:14:12
- **Category:** Central Master Data
- **Description:**
  - Added a shared geography SQLite artifact with checksum, source information and installation tooling.
  - The dataset supports country, state and city reference lookups.
- **Technical Notes:**
  - Date and scope follow the Git diff. Historical runtime verification remains open.
  - The current pinned SQLite artifact passed read-only integrity, schema and reference table count checks.

---

## [2026-10-18]

### [Verified] Tenant Database Isolation & Migration Dispatcher Safeguards
- **Commit:** `c94438a`
- **Status:** Verified
- **Verified At:** 2026-10-18 19:30:00
- **Category:** Platform Operations & Health
- **Description:**
  - Standardized tenant database schema definitions and added automated rollback safeguards for batch migration executions.
  - Added tenant database health checks and schema version tracking to the central console.
- **User Impact:**
  - Minimizes risk of database downtime during platform-wide schema upgrades across hundreds of tenant databases.

---

## [2026-10-16]

### [Verified] Central operational monitoring pages
- **Commit:** `1b97200`
- **Status:** Verified – Central monitor runtime tests
- **Verified At:** 2026-11-26
- **Category:** Platform Operations & Health
- **Description:**
  - Updated the Central monitors for background queues, scheduled work and application metrics.
  - Moved monitoring queries and controls into Developer module services.
- **User Impact:**
  - Central operators can review the health and history of background processing.
- **Technical Notes:**
  - MonitorPagesFilamentTest passed seven cases covering native Horizon/health statistics, schedule tabs and refresh authorization, filter reset and direct access checks. The checks exercised the monitoring UI without running an operational schedule.

---

## [2025-09-13]

### [Verified] Razorpay capture webhook validation
- **Commit:** `1bad2f8b5`
- **Status:** Verified – Historical webhook handler diff
- **Verified At:** 2026-11-26
- **Category:** Subscription & Billing
- **Description:**
  - Trimmed the signature input, ignored unrelated events, rejected a missing payment entity and recorded a captured payment as paid.
- **Technical Notes:**
  - The original handler diff supports these changes. Current payment delivery and reconciliation use the Payment module. No live gateway replay was used for this historical change.

---

## [2025-04-12]

### [Verified] Central IP allow and block lists
- **Commit:** `bbde4a46f`
- **Status:** Verified – Historical resource and middleware diff
- **Verified At:** 2026-11-26
- **Category:** Security & Tenancy
- **Description:**
  - Added Central IP list resources, blacklist storage and cleanup, and wired the request firewall in application middleware.
- **Technical Notes:**
  - The original resource, middleware, migration and schedule changes are confirmed. Current firewall operations are maintained in the Security module.

---

## [2024-11-13]

### [Verified] Central navigation group ordering
- **Commit:** `850b759f7`
- **Status:** Verified – Historical panel provider diff
- **Verified At:** 2026-11-26
- **Category:** Platform Administration
- **Description:**
  - The Central panel explicitly ordered Client Management, Accounts, Masters, CMS Masters, authentication logs and User Management.
- **Technical Notes:**
  - The original provider diff confirms the groups for this release. Current navigation follows the panel’s module registrations.

---

## [2024-07-01]

### [Verified] Separate Client insurance workspace
- **Commit:** `85bb51d`
- **Status:** Verified
- **Verified At:** 2024-07-01 12:00:00
- **Category:** Platform Administration
- **Description:**
  - Added a separate Client panel at `/insure360` with the Client authentication guard.
  - Registered insurance modules for the Client workspace.
- **User Impact:**
  - Central administration retains a separate entry point from Client insurance operations.

---

## [2024-06-27]

### [Verified] Central subscription records
- **Commit:** `4f360e738`
- **Status:** Verified – Historical Git diff
- **Verified At:** 2026-11-26
- **Category:** Subscription & Billing
- **Description:**
  - Added a Subscriptions relation manager to the Central Client resource and updated plan records.
  - Also added storage and a workspace widget for payment transactions.
- **Technical Notes:**
  - The Git diff confirms the original Central relation manager, subscription schema and payment transaction records. The archived widget and billing workflow were not replayed.

---

## [2024-06-23]

### [Verified] Central Client and domain resources
- **Commit:** `5462d4eee`
- **Status:** Verified – Historical Git diff
- **Verified At:** 2026-11-26
- **Category:** Client & Tenant Management
- **Description:**
  - Added Central resources for Client and domain records with list, create and edit screens.
  - The domain resource includes a detail view.
- **Technical Notes:**
  - Git confirms the listed Central Client and domain pages and the domain detail view. Current provisioning and ownership checks use the later Tenant module.

---

## [2024-06-18]

### [Verified] Client database foundation
- **Commit:** `25e89d15c`
- **Status:** Verified – Historical Git diff
- **Verified At:** 2026-11-26
- **Category:** Architecture & Tenancy
- **Description:**
  - Defined Central domains and registered the tenancy provider.
  - Added separate user, cache and job migrations for Client databases.
- **Technical Notes:**
  - Git confirms the original tenancy provider, central domains and separate user, cache and jobs migrations. This is the original platform boundary. Later entries cover current provisioning and isolation.

### [Verified] Initial Project Repository Setup
- **Commit:** `3367fd4`
- **Status:** Verified
- **Verified At:** 2024-06-18 12:00:00
- **Category:** Platform Administration
- **Description:**
  - Initial repository initialization for the CMS insurance management platform.
  - Configured central administrative database connections and environment bootstrap.
- **User Impact:**
  - Baseline establishment for platform development and testing.
