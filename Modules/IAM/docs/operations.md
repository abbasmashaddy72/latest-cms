---
title: 'IAM migration and recovery'
description: 'Synchronize declared permissions non-destructively: create missing definitions, report obsolete definitions, preserve existing grants and clear tenant-specific Spatie cache. LegacyHeadPermissionMigration maps only capabilities already held by active historical department heads to department-specific IAM scopes, including empty denial scopes for false flags; broad historical manageorganization maps only its documented organization/leave scopes. Ambiguous subjects block column removal. The final migration removes four capability booleans after mapping; vacancy, primary and active state remain business invariants. Rollback uses a reviewed database snapshot, not recreated authority flags.'
---

# IAM migration and recovery
