---
title: 'Base flows and failure behavior'
description: "A missing hard dependency, malformed status, duplicate alias, context mismatch, conflict or cycle fails before executable registration."
---
# Base flows and failure behavior

## Installation and module registration

1. Locked dependencies are validated without changing package versions.
2. Product composition loads every module.json through ManifestLoader.
3. ModuleRegistry checks the complete graph and enabled combination.
4. Providers register owned infrastructure only after dependencies pass.
5. An owner provider contributes permissions/migrations/seeders to its existing definition once.

A missing hard dependency, malformed status, duplicate alias, context mismatch, conflict or cycle fails before executable registration. An optional absent dependency is permitted; callers of an absent runtime adapter receive an explicit unavailable result. disablePlan produces a dependency-ordered proposal and never changes files or tenant data. Cascading requires an explicit caller choice.

## Runtime access

The caller obtains a ContextProvider snapshot, requests ModuleAccess.decide, and separately requests ActorAuthorizer.allows for its backend action. Tenant's adapter compares the snapshot to the actual tenancy context, checks global enablement and resolves active subscription module requirements. Central availability reflects installation only; it never grants actor permissions. Anonymous, wrong actor, wrong tenant and missing adapter paths deny action authorization.

Existing Tenant.hasModule/hasAnyModule/hasAllModules use the same Tenant-owned decision path. The subscription resolver returns independent model snapshots so an attempted failed identity change cannot mutate cached authorization data. Repeated entitlement checks keep their existing query-free cache.

## Settings and data

Settings reads select the explicit central/tenant context, load one grouped schema through a scoped cache and decode typed values/defaults. Saves validate definitions, encrypt secrets and upsert in an application transaction. Cache invalidation occurs after commit. A rollback leaves both stored values and committed-cache state intact. Dynamic attribute persistence stays neutral; rendering stays in the UI owner.

Geography queries use the configured shared SQLite connection. The bundled snapshot is populated and ships with stable IDs for regions, subregions, countries, states, cities and postcodes. The application validates country, state and city selections against that hierarchy. Composer verifies the bundled snapshot before Artisan runs. See [Base operations](/docs/1.0/base-operations#geography-release-artifact) for installation and configured-path checks.

## Diagnostics, audits and reports

Optional diagnostics require strict true global/category flags before the payload closure runs. Redaction occurs before sink delivery. Sink/payload failures cannot alter a business result or recursively record themselves. Required errors use a separate error method even when optional diagnostics are off.

Mandatory AuditEmitter captures the active connection and redacted context, then writes after commit. A rollback emits nothing. The unique scoped receipt makes committed retries idempotent. Missing persistence or a wrong tenant context raises an error. Routine model activity and mandatory action audits have separate retention rules.

Spreadsheet exports pass untrusted strings through the binder, including notes and legends. Leading whitespace/BOM followed by equals, plus, minus or at-sign is forced to text. Numeric money and spreadsheet date serials retain numeric types. Domain query scope and private-download authorization remain outside Base.
