# Developer

Developer owns central incident collection, review history, sanitized AI diagnosis proposals, read-only operational health, module inventory, permission inspection and architecture compliance reports. Optional debug/performance producers and operational alerts are disabled by default. Error, failed-job and schedule-failure capture remains independent of optional debugging. Raw exception messages, SQL bindings, prompts and customer data are excluded from diagnostic storage.

Module documentation covers the implemented entry points and limitations in [docs/overview.md](../../resources/docs/1.0/developer-overview.md), [docs/operations.md](../../resources/docs/1.0/developer-operations.md) and [docs/configuration.md](../../resources/docs/1.0/developer-configuration.md). Horizon profiles are configuration budgets with explicit unmeasured memory/CPU assumptions; only staging load evidence establishes deployment capacity. AI proposals are bounded, sanitized, reviewed output and never patch application code automatically.

Run architecture:check for current source findings and foundation:docs --check for documentation freshness. Missing or stale runner evidence remains unknown and blocks readiness. Native tests, service/browser/load acceptance and final phase acceptance are deferred; this checkpoint does not certify completion of phases 01–15.

implementation adds executable full-text requirement/freshness coverage, discovered surface reconciliation, widget/config/docs/migration checks and truthful category/severity counts. `php artisan architecture:check --output=storage/generated/evidence/current.json` writes a bounded report after `mkdir -p storage/generated/evidence`. Add `--baseline` only when a compatible, source-matched baseline actually exists. `scripts/architecture-ci.sh` propagates nonzero status for blocking/unknown checks. Persistence requires current central manage_architecture_findings authority; unattended CLI scans stay read-only. A stored review exception is visible history, never suppression of a required release finding.

Current controls include stale-state remediation checks, immutable AI proposal disposition, audited expiring optional diagnostics, registered EngineeringOverview and source-matched deployment evidence validation. Read [flows](../../resources/docs/1.0/developer-flows.md), [developer KT](../../resources/docs/1.0/developer-developer-kt.md), [permissions](../../resources/docs/1.0/developer-permissions.md), [widgets](../../resources/docs/1.0/developer-widgets.md) and [testing](../../resources/docs/1.0/developer-testing.md). Runtime LaRecipe entry: /docs/1.0/developer-overview; production operations: /docs/1.0/developer-operations, both guarded. Actual queue validation and six named/custom profile previews remain distinct from measured capacity. developer:deployment-check --plan documents required receipts without releasing code.


The Central Horizon and Pulse monitors are tabbed Filament 5 pages. See [operations](../../resources/docs/1.0/developer-operations.md) for native component reuse, permissions (`manage_horizon` for retries), embedding limitations and local verification.

## Maintainer and operator reference

**Purpose:** Engineering diagnostics, platform auditing, Horizon profiles and release tooling. **Execution contexts:** `central`, `tenant`. The `requires`, `dependencies` and `optional` relationships are defined in `module.json`; optional modules are never a substitute for authorization or tenant-context checks.

**Configuration files:** `config/config.php`, `config/diagnostics.php`, `config/failed-job-monitor.php`, `config/foundation.php`, `config/horizon.php`, `config/larecipe.php`, `config/permissions.php`, `config/pulse.php`, `config/tooling.php`

**Module route files:** No module-level PHP routes declared under `routes/`.

**Relevant Artisan commands (discoverable in this snapshot):**

- `php artisan developer:status --help` — inspect parameters, tenant selection and write effects before invoking.
- `php artisan horizon:profile --help` — inspect parameters, tenant selection and write effects before invoking.
- `php artisan developer:deployment-check --help` — inspect parameters, tenant selection and write effects before invoking.
- `php artisan labels:check-and-manage --help` — inspect parameters, tenant selection and write effects before invoking.

**Integration and safety:** Use preview/plan and authorization controls for release/profile changes; do not expose incident data to tenant users. Configuration files represent code defaults; deployment credentials and runtime secrets must remain outside Git. Use `php artisan list` and each command's `--help` after installing dependencies. File names and manifests were checked statically; no Artisan commands, migrations, seeders or tests were executed for this documentation change.

## Module wiring

| Relationship | Declared modules |
| --- | --- |
| Required infrastructure (`requires`) | `base`, `filament`, `tenant`, `iam` |
| Domain dependencies (`dependencies`) | None |
| Optional integrations (`optional`) | `security`, `ai`, `comms` |
| Execution contexts (`contexts`) | `central`, `tenant` |
