---
title: "Developer operations"
description: "Analyzer1.3.0 emits20category statuses, dated evidence references, severity/category counts, requirement coverage and an incomplete/ready_for_acceptance verdict."
---

# Developer operations runbook

## final compliance gate

Analyzer1.3.0 emits20category statuses, dated evidence references, severity/category counts, requirement coverage and an incomplete/ready_for_acceptance verdict. Any required missing/blocked/failed/stale/future/source-mismatched evidence keeps the gate incomplete. Static analysis is reported separately; it cannot establish runtime isolation, package compatibility, private search behavior, CMS visual parity or workload capacity. No score overrides a blocking finding.

Use `architecture:check --output=storage/generated/evidence/current.json` for a read-only current scan and fingerprint comparison. Output and baseline paths must remain in the existing protected evidence tree; baseline reports are bounded. CI entry is `scripts/architecture-ci.sh [acceptance-manifest] [baseline-report]`; its exit status fails on unknown/blocking checks. Do not rename manual assertions to simulate trusted runner results. Artifacts must be reviewed with their commands and actual output; producer metadata is not cryptographic provenance.

For isolated local native verification, use `APP_ENV=testing php artisan architecture:acceptance-native` with uncached configuration and recovered locked dependencies. Its source-matched manifest includes raw JUnit/console hashes and per-case results. Supply the printed manifest path to the analyzer. A complete native pass supplies only the native-suite check; missing browser, production-service, checker-family and omission-review evidence continues to block release. Do not invoke this test runner in production or tenant context.

The dashboard/source store requires a current central operator with manage_architecture_findings for writes. No unattended CLI persistence bypass is provided. Finding review reauthorizes under lock, rejects changed observed state, redacts reasons and requires mandatory audit. Exceptions have an accountable owner, reason and review expiry within90days; critical findings cannot be excepted. Stored exceptions never remove required CLI findings. Resolution needs a current source/analyzer scan, an absent fingerprint and a verified category. Reappearance reopens resolved findings as regression; expired exceptions reopen. No AI suggestion is a verified fix.

ComplianceRetention supplies a separate, manually reviewed bounded policy: the latest run, current-source scans, every finding/review source, and all finding/review audit history are protected. Eligible obsolete unreferenced scans require current view_architecture_compliance and manage_developer_retention, a durable pre-deletion audit intent, locked reauthorization, and a limit of 1–500. No automatic compliance prune is enabled. Existing diagnostic pruning is separate and never removes Security audit. Native retention fixtures cover reference protection, audit failure and current authority; production SQL concurrency remains unverified. Source scans parse module sources and hash application files; run them deliberately, rather than on every widget poll. The dashboard limits inline findings to200; the findings resource and JSON retain the full inventory.

The operational owner is `developer`. Sanitized failure/performance producers create deduplicated central Issue records. Operators review explanations, optional bounded AI proposals and remediation history. Horizon profile preview validates budgets; module/operation/compliance/permission pages are central and guarded. AcceptanceEvidence attaches dated source-matched runner artifacts.

## Before a deployment

Read the final consolidation reports and the module migrations. Back up the affected central/tenant databases, validate the configured provider/worker/storage environment, and stage the applicable acceptance scenarios. Command inventory: `ArchitectureCheck`, `ExportModuleInventory`, `HorizonProfile`, `ModuleStatus`, `PruneDiagnostics`. A listed command is not authority to run it in production.

## Failure response

Identify release, tenant, actor, request/job and owned operation from sanitized evidence. Recheck availability and current permissions. Review uncertain external delivery or financial outcomes before replay; a retry is not proof of idempotency. Do not put secrets or customer documents in diagnostics.

## Current limitations

Source checks do not establish acceptance. Isolated native receipts cover only their recorded cases. Capacity is unmeasured, live provider calls and production database/browser gates remain open, and unknown/stale/critical findings block the CI verdict. Alert recipients and retention require deliberate configuration.

Source identity includes owned schemas and reference data. Runtime SQLite databases and their journals under the root database directory are excluded, so a recovered source checkpoint does not depend on disposable fixture database bytes. Native execution requires the same source identity before and after the run.

The deployment sequence and shared worker restart procedure are in the product operations runbook. Security audit retention remains owned by Security.

## Retention controls

developer:prune previews eligible counts. Applying retention requires --execute, --reason with 15–1,000 characters, and --limit from 1 to 2,000 (default 500). The command denies an initialized tenant context. Operations exposes the same bounded review action to active central users with manage_developer_retention. A mandatory audit intent is persisted before deletion; failure blocks the operation. Eligible issue rows and analysis parent rows are locked and rechecked in the transaction. Child occurrence/remediation/analysis rows cascade with deleted issues. Standalone analysis counts are reported separately. A completion receipt records the operation and counts. Security audit, financial history and deployment receipts are outside this pruning query. Preview counts may change before execution.

## Releases and remediation

developer:release RELEASE --commit=FULL_SHA --reason=REASON previews a receipt for the current source. Add --execute to append it after deployment; --state=rolled_back records a deliberately completed rollback. The caller supplies the release label and full commit hash; no APP_RELEASE setting is needed. Receipts are immutable and deduplicate release/commit/state/source identity. This command records an event and does not deploy code.

Issue records retain environment/module versions, the current request/job/actor and release, aggregate recurrence counts and a bounded recent occurrence timeline. The incident UI shows the latest twenty occurrence and remediation entries. A remediation action records the current developer, reason, commit/PR, measured before/after duration/query/memory values and optional related AI analysis ID. Selecting Escalated uses the separately configured escalation audience and cooldown; disabled/unavailable alert delivery cannot undo the recorded remediation. No automatic code correction or production retest is performed.


## Horizon and Pulse monitors

The existing central `HorizonMonitor` and `PulseMonitor` pages present tabs without registering further navigation pages. Horizon reads its native Redis job, supervisor, workload and metrics repositories; the monitor does not deserialize payloads or reveal exception stack traces. Pulse uses its native aggregation and graph APIs, so displayed event counts reflect recorder sampling and bucket retention rather than full traffic. Both dashboards refresh their visible metrics (Horizon 20 seconds; Pulse 30 seconds), and expose a manual refresh.

Viewing Horizon requires `page_HorizonMonitor` and `view_horizon`. Retrying a failed job additionally requires the new **central-only** `manage_horizon` custom permission, a deliberate confirmation and a cache lock (shared across hosts only if the configured cache is shared) that limits immediate duplicate requests. A dispatched retry is not evidence that the job is idempotent or that it completed. Regenerate permissions using the project's supported `php artisan permissions:generate --scope=all` workflow and grant `manage_horizon` only to designated operators. Pause/continue/terminate commands are intentionally not exposed in these pages: their native process signals may not control other hosts.

Viewing Pulse requires `page_PulseMonitor` and `view_pulse`. The Live Pulse cards tab embeds the original dashboard on the same origin, reusing its packaged Livewire charts and cards. If the dashboard is on a separate domain, or response frame restrictions prevent embedding, open the separately protected native dashboard instead. Native Horizon/Pulse routes have their own authorization and central-context middleware.

Local browser verification: check both pages with authorized/unauthorized central users and a tenant context, Pulse period filters and chart/card loading, Redis/Horizon unavailable states, retry behavior after role revocation, and no PHP/Livewire errors during polling. Verify installation-specific assets, CSP, reverse-proxy response headers, queue traffic and tenancy context in the target environment.

## Horizon application

Operations can preview all six named profiles or validated custom CPU/RAM overrides. horizon:profile --dry-run provides the same preview. Use --apply --reason=REASON deliberately from central console context to save an override. Strict numeric validation, container budgets, a local exclusive apply lock, an audit intent and atomic rename protect the write. The application records a saved-file digest. Running workers are unchanged until the deployment restart procedure is performed. Source/profile previews remain distinct from measured capacity.

Operational health shows stored central DB/Horizon/Pulse/Redis/scheduler information and recent deployment receipts. Storage writes, tenant DB switching and live mail delivery remain explicitly not_probed. Missing receipt/metric tables report unavailable and do not establish a successful deployment. Apply the central Developer history migration before using these new timeline/history controls.

## Current profile and release evidence review

Preview horizon:profile --profile=small-shared --dry-run. Custom example: horizon:profile --profile=custom --cpu=4 --ram=8192 --mode=shared --reserve=4916 --hosts=2 --cluster-workers=24 --peak-memory=256 --dry-run. These values are illustrative assumptions. The six minimum workload supervisors isolate critical, delivery/default, bulk, long, payments and provisioning. Auto-balanced delivery/bulk minimum processes are zero per queue so minimum allocation cannot exceed the total supervisor cap. Queue wait thresholds remain required; no measured starvation guarantee is inferred.

Preview compares actual queue configuration rather than the resolver's suggested retry_after alone. Redis driver, after_commit, ten-second timeout/retry margin, wait thresholds, unique queue ownership and node/cluster caps must validate before an override can be applied. Supply --mode and --reserve only after reviewing host services. Effective cgroup limits may reduce declared resources and reject the profile. All hosts must share the reviewed Redis topology/prefix and cluster cap; scheduler locks require a shared compatible cache. Older deployments must drain long/payment/provisioning operations before a controlled restart.

developer:deployment-check --plan prints required evidence keys and current source identity; it performs no release action. With --manifest=LOCAL_PATH, each check requires passed status, current source_hash, fresh verified_at, nonempty command/evidence path and evidence_sha256. Artifact bytes must match and resolve under the protected evidence directory. Architecture requires ready_for_acceptance and zero blocking findings. Missing, deferred, future, stale or mismatched receipts block. This validates operator-supplied evidence assertions, not an independent execution of their commands; release approval and reviewed staging results remain necessary. No current release-ready manifest is supplied here.

The required keys are composer, syntax, static_analysis, module_graph, architecture, migrations, environment, frontend, owner_consumer_tests, tenant_isolation, browser_visual, production_services, recovery_rollback and worker_restart. Finish all owners before implementation acceptance. A deployment receipt is an operational fact about an already completed rollout, never permission to skip these gates.

Temporary diagnostics require deployment opt-in plus manage_developer_diagnostics. Review effective policy and expiry in Operations. Config-only changes need the normal deliberate cache/worker reload sequence; the bounded shared-cache override resolves at use and expires without a scheduler. Audit/storage failure must be investigated before another change. Keep APP_DEBUG false and never send raw stack arguments, prompts, binding values or customer documents to AI.

Incident AI review supports accepted_for_testing, rejected and superseded, with immutable suggestion and append-only reason history. Only a review_required proposal can change disposition; testing and fixed status remain separate. Operational alert delivery rechecks current audience and suppresses acknowledged/fixed/ignored incidents. Unknown SMTP outcomes use Comms review rather than blind automatic resend.

## Scheduled maintenance and execution history

`ScheduleCatalog` parses real Artisan registrations and command classes, and inspects native scheduled Job/callback metadata. Names are not module prefixes. Central Schedule Monitor uses native SQL-paginated history and custom-data pagination for the finite command/schedule definitions. Existing history remains intact; pre-change ownership fields are not silently rewritten.

`Modules\Tenant\Jobs\RunScheduledMaintenance` is an explicit allowlist, not an arbitrary command executor. It moves scheduled cleanup/report pruning, subscription expiry, commission-count/TDS dispatch, policy status/renewal maintenance, petty-cash dispatch, backup scheduling and Central log/firewall retention off the scheduler. Root fan-out reads 51 ready tenants, dispatches up to 50 isolated tenant jobs plus a continuation, and preserves inactive tenant housekeeping. Existing commands and domain services still own effects. Central work and per-tenant selection are enforced in the handler; current module availability is rechecked.

The existing `redis_long` connection and `long` queue are used; job timeout 1500 seconds < existing Horizon long supervisor 1800 < reservation 1900. Unique dispatch keys and an independent execution lock bound duplicate work. Idempotent maintenance retries use 60/300/900-second backoff. One configured long worker limits simultaneous tenant work; operators must monitor backlog rather than increasing concurrency automatically. No provider credentials or request content enter job payloads.

Scheduler lifecycle history measures dispatch; `ScheduledMaintenanceExecution` events create separate queued-handler rows with their own task identity. Failures store exception class and exit status only. A failed monitoring write cannot replay a completed domain operation. Worker termination can leave a stale-running row; absent completion is not success. The wrapper does not convert lightweight heartbeats, bounded recovery relays, catalogue/permission sync unnecessarily. Financial and policy dispatchers retain their existing domain jobs, but their tenant sweeps now execute in bounded queue pages.

A completed maintenance-wrapper row certifies the original command returned successfully. Commands such as commission-count/TDS, policy status and petty-cash maintenance may dispatch additional owner jobs; their downstream success must be checked in the domain workflow/Horizon history. The wrapper never invents completion of nested work.


### Complete scheduler classification

The registered scheduler contains 29 events. Fourteen fixed maintenance operations use `RunScheduledMaintenance` (including the separate API provider registration). Tenant work reads at most 51 Central tenant rows, dispatches 50 context jobs and one continuation; it does not initialize tenant databases in the scheduler. `activitylog:cleanup` retains its exact `created` / 30-day arguments, preserves mandatory audit receipts, and includes inactive ready tenants as housekeeping. Other business work rechecks module entitlements before dispatch.

CMS due publication, Comms scheduled processing and CRM reminders queue bounded context work through their owner commands. AI monitor/model synchronization already queues provider calls. Comms manager reports/recovery, IAM account recovery and Payment recovery are existing bounded dispatchers. Support relay is bounded to 100 eligible outbox entries and queues delivery; it performs no provider delivery in the scheduler. Catalogue and Central permission synchronization operate on finite installed metadata; heartbeats and Horizon snapshots remain lightweight synchronous tasks. Backup scheduling and Central log/firewall pruning now also run in the existing long queue; their original services and retention policies remain authoritative.

Verify configured frequencies, module gates and queue ownership with `schedule:list --json` and the Schedule Monitor. A dispatch receipt is not proof of completion of its downstream financial/provider job. Monitor worker backlog; deploy the ordinary controlled worker reload only after pending long operations are drained. No live scheduled maintenance should be run merely to validate registration.
