---
title: "Security operational recovery and retention"
description: "Impersonation requires a 10–500 character reason, current active operator permission, active tenant/subject and a registered HTTPS tenant domain."
---

# Security operational recovery and retention

Impersonation requires a 10–500 character reason, current active operator permission, active tenant/subject and a registered HTTPS tenant domain. The one-use token is stored only as SHA-256, reason encrypted, with an absolute expiry epoch independent of tenant timezone. Start/end/expired events correlate actor, subject, tenant, reason, IP, agent and hashed session; active leases expire after 15 minutes and logout ends them. Legacy unrecorded Stancl tokens are rejected. security:prune is dry-run by default and requires an authorized actor plus explicit tenant scope. Only old allowlisted operational classes are deletable; critical and sensitive audit remain protected. Quarantine stays private and requires reviewed owner-scoped cleanup; no blanket disk deletion is performed.

## Audited retention controls

SecurityOperations is a Central-panel-only page gated by manage_security_retention and current Security availability. Both actions require a 15–1000-character reason, review and a batch limit of 1–2000 (default 500). UI database transactions are disabled for these actions so the audit intent persists before deletion. Services reject an existing audit transaction.

SecurityRetention previews scoped operational events and deletes only old firewall.rejected, upload.rejected and security.health events of noncritical recognized severities. Critical events, sensitive audit and impersonation history are excluded. The central CLI security:prune defaults to preview; execution additionally needs --execute --reason and a validated --limit. It requires an explicitly authenticated operator context; an ordinary unauthenticated CLI cannot grant itself authority.

QuarantineRetention handles only the current filesystem/context prefix. It inspects at most 10,000 flat entries, reports capped scans accurately and selects aged UUID-v4 .quarantine objects. It uses a scoped lock and rechecks expiry before deletion; public disks are rejected. Ordinary files, other contexts and recent objects are protected. Failed deletes are counted; object deletion is not a database rollback operation. Audit intent is retained if completion recording fails. Real local/remote filesystem, locking and scanner acceptance are deferred.

Impersonation is indicated by a floating banner in authenticated tenant panels. The banner is backed by an active, tenant-matched, subject-matched lease, and the Stop Impersonation button submits a CSRF-protected POST request, revokes the lease, and logs out the tenant guard, and returns to the central admin URL derived from APP_URL.

SecurityOperations is implemented under `Modules\Security\Filament\Central\Pages`; tenant panels never register its route. The impersonation banner renders as an in-flow, centered, wide notice above the tenant topbar, so it does not cover sidebar or navigation controls.
