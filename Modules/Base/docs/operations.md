---
title: "Base — operations"
description: "Use foundation:check to validate installation dependencies and common standards before enabling a module."
sources:
  - composer.json
  - scripts/database/install-geography-world-sqlite.sh
  - scripts/database/check-geography-sqlite.php
  - Modules/Base/app/Console/InitializeGeography.php
  - Modules/Base/app/Geography/GeographySchema.php
---

# Base operations and retention

Use foundation:check to validate installation dependencies and common standards before enabling a module. Invalid combinations fail before provider surfaces register. disablePlan returns a reviewed dependency order and does not edit statuses, revoke grants, drop tables or cancel subscriptions.

Use foundation:docs to rebuild private versioned pages from owner Markdown. The builder validates completeness, sources, target collisions and links before publication, then removes obsolete files it previously generated. It retains inherited pages behind explicit internal authorization. Use --check in CI for drift. Never copy technical sources or search indexes into public assets.

Optional diagnostic recording defaults off. Enabling it requires both global and declared category boolean flags. The default sink redacts before logging, bounds nesting/length and prevents recursive recorder failure. Keep temporary incident diagnostics scoped and disable them after the incident. The configured seven-day diagnostic policy does not authorize deletion of financial or mandatory audit history.

activitylog:clean supports a positive --days retention window and --dry-run. It prunes only optional model activity with a null mandatory receipt. The inherited tenant-aware activitylog:cleanup command also excludes receipts and requires positive --keep-days. Neither command deletes mandatory records. Use an explicitly reviewed history retention/recovery procedure for mandatory audits; there is no automated mandatory-pruning command.

Mandatory audit emission captures the matching persistence connection and context, redacts values, schedules after commit and uses a unique scoped identity. A rollback emits nothing. A failed required write raises an error; operators should resolve the storage failure and retry the same caller key instead of manufacturing another audit identity.

base:geography:init validates the complete geographic SQLite snapshot on the explicitly configured shared reference connection. It does not import World JSON, create application geography tables or run migrations. Preserve the bundled snapshot. The consolidated application migrations target fresh databases; an existing schema requires a separately reviewed upgrade mapping.

This checkout uses the explicitly selected fresh-only migration baseline. API authentication, CMS drafts, AI monitoring and insurance commission provenance are defined in their owning create migrations; redundant add migrations were removed. The source audit rejects incremental alterations and duplicate names. Verify Central and all insurance-line Tenant installs, repeat execution, rollback and database isolation on disposable databases. Existing populated databases require a separately reviewed upgrade plan; this baseline does not supply one.

Exports keep private-download authorization in their UI/domain adapter. Formula-like strings, notes and legends are text; numeric values remain numeric. Do not expose generated private report files through public disk URLs. The default-disk checker requires a written owned exception for a deliberately fixed disk.

Use Git checkpoints in a working repository for recovery; distributed ZIPs intentionally exclude Git metadata. Preserve runtime data and dependencies during source replacement.

## Bounded scheduled maintenance

Tenant owns the tenant-aware `RunScheduledMaintenance` wrapper; Base only defines its monitoring event contract. Its fixed allowlist delegates to existing owner commands; it contains no duplicated domain calculations. Scheduled tenants are selected in finite 50-record pages and processed with verified `--tenants` scope. The handler restores Central context, rechecks module availability and uses the existing redis_long/long worker with unique dispatch and execution locks. Maintenance commands remain available directly to operators with their original options. Developer monitoring consumes the sanitized lifecycle event when available; monitoring is not a domain dependency. See [Developer operations](/docs/1.0/developer-operations) for queue limits, retries and dispatch-versus-execution history.


## Geography release artifact

The shared geography snapshot is immutable reference data. A normal
`composer install` checks the bundled snapshot before Artisan runs. Use
`composer geography:install` to verify or repair it independently. The installer
reuses a verified cache or downloads the pinned release. It checks the SHA-256,
SQLite integrity and six populated reference tables, including postcodes, before
replacing the bundled file. The deployment runbook describes the strict
preflight for releases.

`base:geography:init` validates the configured path through the application connection. Relative `GEOGRAPHY_DATABASE` paths resolve against the release root; absolute paths support a shared immutable artifact outside release cleanup. The web and worker users require file read and parent-directory traversal permission. Do not repair an LFS pointer by creating or seeding a new empty SQLite database. Verify both the deployment artifact and the configured runtime path.
