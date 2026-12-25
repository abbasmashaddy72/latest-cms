---
title: "CMS operations"
description: "This source release remains pending native acceptance."
---

# CMS operations runbook

This source release remains pending native acceptance. Acceptance testing, migrations, scanner/provider/storage operations, scheduler/queue execution and deployment remain deferred.

## Deployment sequence

Back up the central and applicable tenant CMS schemas and originals. Review the consolidated CMS create migrations, including `2026_10_07_000001_create_publication_tables.php` and `2026_10_04_000059_create_reusable_sections_table.php`, for immutable publishing and reusable content controls. Execute them only during a reviewed **empty-database** installation; a populated legacy database needs a separate compatible upgrade plan. Synchronize the newly declared reusable-section permissions; do not grant them automatically to every user. Preserve existing content IDs and accepted handoffs.

CMS originals and variants both use the built-in private `local` disk, supported GD codecs and the Laravel default cache store for locks. On multiple nodes set `CACHE_STORE=redis`; cache paths carry the hashed context. Inventory historic public media, copy/verify originals into the private context disk, update owned references and explicitly revoke/remove the old public paths through a reviewed migration. This legacy migration is not yet implemented or executed. Back up retained original files before history restoration or cleanup.

CMS Smart Images are implemented locally with lazy loading, without a `dietercoopman/smart` package dependency. Verify image/media parity and Composer discovery during a native fresh install. Run the approved source/build and then acceptance checks. Restart workers only in the deployment window, following the product procedure.

## Publication and recovery

`cms:publish-due` applies at most 100 due records per content type/context by default. Each current owner is locked and reauthorized; publish/unpublish outcomes are immutable. Denied/failed schedules pause. The command continues after a context failure, restores the canonical tenant/guard boundary and returns a failure result. `--tenant`, `--after` and `--limit` select a bounded tenant slice. The queued all-tenant schedule now advances through bounded continuation pages; manual `--after` / `--limit` still selects a bounded slice. Invalid conflicting context options are rejected before Central publication.

Configure `cms.publishing.operator_ids` per context for failure recipients. The Comms adapter checks current active users and content view/update authority and enqueues a minimal durable message after the content commit. No real message was sent in this implementation work. Comms unavailability or enqueue failure does not roll back content; use the publishing widget and sanitized logs to review. A persistent notification retry/delivery-health link for failed enqueue is still open.

Recover from the content record with a review reason after checking the saved dates and content. Recovery keeps the dates but creates a new generation and current owner. An expired window remains unpublished. History restore produces a draft, clears schedules and does not resurrect a physically removed file.

`cms:prune-image-variants --actor=ID` is a read-only preview for the current central context. Add `--tenant=KEY` for one tenant. `--apply --reason=... --limit=100` requests bounded deletion of expired variants after current authority is rechecked and a request audit is emitted. Originals, content history and another context's cache paths are excluded. This command has not been executed. Cache-retention audit/storage compensation still needs fault-injection acceptance.

## Current gates

Native CMS migrations, tenant/central/unknown/inactive/disabled/unentitled/public/admin fixtures, upload/scanner failure, original/cache isolation, revoked permissions, concurrent/stale editor saves, schedule retries/expired windows, reusable publication, native browser visuals/accessibility/zoom/RTL, SEO/sitemap and calibrated image/LCP/CLS budgets have not passed acceptance. Physical media-version retention, historic shared-collection restoration, complete reference assets/provider examples, full registry/dashboard-preference integration and native clean-install parity remain verification gaps. Queue capacity remains unmeasured.

## Scheduled context workers

The provider schedule runs `cms:publish-due --all-tenants --queued` every minute with overlap/one-server guards. The command only dispatches work; manual invocation without `--queued` retains synchronous behavior. `PublishScheduledContent` uses the shared `Tenant\Jobs\ScheduledContextTask` boundary: at most 25 active, ready tenant identifiers are dispatched per coordinator page, with continuation to later tenant keys. Central contexts are explicitly dispatched for CMS and Comms, never for CRM. Context jobs validate module/tenant availability again and restore the previous tenant/guard/configuration after handling.

These jobs use `redis_long` / `long`, timeout 1200 seconds, uniqueness TTL 1800 seconds and execution lock 1300 seconds, beneath the existing long-worker timeout/retry-after chain. There is one automatic attempt; ambiguous messaging is not silently replayed. Per-context start/completion/failure events feed the existing central Schedules & History store. Domain state/outbox history remains authoritative; a dispatcher finishing does not prove every context succeeded. Watch failed jobs/history and review delivery uncertainty before an authorized retry.

CMS delegates to ContentLifecycle, retaining per-content batch limits, owner authorization, locked schedule keys and immutable outcomes. Failed/denied schedules remain paused for review; the queued context reports failure without undoing earlier valid publications.

The additive reusable-section upgrade migration supplies `draft_payload`, `draft_revision` and the nullable indexed `draft_publish_at` used by reusable-section drafting and scheduled publishing. Run Central and entitled Client migrations before restarting workers. A missing column is a schema failure, not a schedule to discard. Shared scheduled jobs stop after three consecutive failures per class/context; after migration and verification, reset the affected context with `scheduled:resume`. This does not replay all failed jobs or alter publication dates.
