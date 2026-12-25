# Scheduled-work monitor

## Overview

Review registered Schedules, recorded History and the Commands catalogue. The command filter searches the catalogue; it does not execute a command. A registered schedule does not establish that its last execution succeeded.

## Reviewing history

Filter recorded history by status and module, then compare the intended schedule and time. Refresh updates the view. If history is unavailable, ask the platform operator to investigate rather than treating the empty display as proof that no work ran. This page does not offer an unrestricted command-execution control.

## Finding scheduled work

The Available schedules, Execution history and Artisan commands tabs use native Filament table-header tabs and paginated tables. Switching datasets clears the previous search, sorting, filters and pagination; tab updates recheck access and reject unknown modes. Search by command/description and filter by module, task type or status; sortable columns and 25/50/100 rows per page keep long histories usable. Command definitions are discovered from the booted Artisan registry, including commands registered by module providers. The monitor does not execute arbitrary commands.

Artisan command ownership comes from its implementation class. Scheduled queued Jobs and callbacks are identified separately, including provider-defined API retention. Framework and application commands are distinguished from module commands without guessing from their name prefix.

## Queued maintenance

Heavy scheduled retention, report cleanup, subscription expiry and insurance maintenance run through the existing long-work queue. A scheduled row records the dispatcher; completion of that row only means dispatch succeeded. Separate queued history rows record actual handler start, completion/failure, duration, exit code and verified tenant context. A task without recorded handler history is not proof of success. Historical rows are retained.

Tenant housekeeping includes inactive ready tenants so expired runtime/report files are still removed. Business maintenance additionally checks tenant module availability. Pending/unprovisioned databases are skipped. Operators should investigate a growing long-work queue or stale-running handler rather than manually replaying uncertain work.

A completed queued command can itself have dispatched follow-up jobs. Check the owning workflow and Horizon for those downstream jobs; the monitor does not label unobserved nested work successful.
