---
title: 'Developer flows'
description: 'The final compliance flow starts with a central read-only CLI scan or a current authorized dashboard action. Canonical manifests/graph, source AST/conventions, full-text requirement ownership and dated acceptance references produce a source-hashed report. Missing dynamic evidence stays unknown. CI consumes the same command’s exit status. No scan deploys, migrates, sends mail or accepts a requirement merely because a class exists.'
sources:
  - Modules/Developer/app/Diagnostics/IncidentRecorder.php
  - Modules/Developer/app/Diagnostics/RequestMetrics.php
  - Modules/Developer/app/Http/Middleware/MeasureRequest.php
  - Modules/Filament/app/Diagnostics/LivewireDiagnostics.php
---

# Developer flows

Dashboard persistence checks current authority and source identity before and inside its central transaction. Observed findings update metadata under locks; resolved reappearance becomes regression and expired exceptions reopen. Reviewed state transitions reauthorize under a row lock, reject changed observed state and write mandatory audit/review history atomically. Resolution requires absence from a current verified-category scan; exception reviews do not suppress the release gate. The IAM inspector checks operator access before records and reports the actual backend Gate decision alongside policy scope evidence, including discrepancies.

Developer observes central operational evidence; domain owners retain policies, ledger, credits, provider delivery and tenant lifecycle. Every user operation starts with DeveloperAccess: active CentralUser, central context, current permissions and enabled Developer. Customer/sub-agent and tenant panel access is denied independently.

| Flow | Entry and authority | State and boundary | Recovery |
|---|---|---|---|
| Required incident | Exception reporting, failed-job/scheduler event or neutral error port | Redactor removes sensitive values before IncidentRecorder fingerprints module/operation/tenant/source, locks the central issue and appends bounded occurrence receipts | Recorder recursion guard and safe fallback preserve the originating business outcome; recording failure is not success |
| Optional performance | Developer performance category enabled | RequestMetrics groups repeated queries by connection, query fingerprint and source line. MeasureRequest records bounded evidence after the response. Slow Central Livewire events also distinguish the resolved component or bundle. | Local capture is enabled by default. Deployed capture requires opt-in and uses the configured sampling rate. The recorder audits automatic Ignored decisions and reopens them if the expected-query limits are exceeded. |
| Incident transition | IssueResource → IssueActions, manage_developer_issues | Reload under lock, reauthorize, reject stale status, append sanitized reason/commit/metrics and mandatory audit | A recurrence after fixed creates regression; acknowledgement suppresses delivery |
| AI proposal | analyze_developer_issue plus current AI availability/config | AI owns sanitized provider work and budget outside the issue transaction; Developer validates/allowlists output and reauthorizes under issue lock before saving review_required | Missing AI leaves manual explanation available; revocation during provider execution prevents saving a newly privileged result |
| AI disposition | manage_developer_issues, exact issue/analysis ID, reason | Parent lock before analysis; one review_required → accepted_for_testing/rejected/superseded change; append audit and immutable event | Repeated or foreign-issue review is rejected. Accepting does not apply code or mark the incident fixed |
| Required incident alert | Explicit enabled policy and configured on-call IDs | DeveloperOperationalAlert composes a sanitized Comms outbox payload with an authorization subject; no SMTP in issue transaction | Rate-limited normal/escalation keys. Delivery rechecks module, enabled alert policy, active current recipient grants and incident state |
| Profile selection | Operations preview or central horizon:profile | Pure budget resolution plus actual connection/timeout/commit/wait validation; explicit console apply audits and atomically writes override | Invalid preview returns blocked; apply never restarts workers |
| Temporary diagnostics | Explicit deployment opt-in plus manage_developer_diagnostics and reason | Shared-cache lock; audit intent precedes bounded 1–60 minute override of a registered category | Policy resolves on use, expiry returns deployment defaults. Cache failure denies optional diagnostics; no required errors/audits are suppressed |
| Deployment evidence | developer:deployment-check | Current source hash; required check receipts, ages, statuses, local evidence digests and incomplete architecture rejection | Plan is informational. Blocked/deferred checks never become readiness; no deployment/migration/restart/message runs |

Incident storage, history, analyses and release receipts are central. Security retains its original record and audit ownership; SecurityExplanation renders neutral findings without moving them. Comms remains delivery owner; root composition owns cross-module adapters.

Acceptance is deferred. These boundaries describe source behavior, not observed SMTP/Redis/production SQL or browser success.
