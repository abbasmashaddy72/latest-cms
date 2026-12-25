---
title: 'IAM capabilities and Shield'
description: 'The installed Shield hook is configurePermissionIdentifierUsing and rejects underscores in display identifiers. IAM uses colon-delimited Shield identifiers, with explicit central and portal namespaces where resources share basenames; existing backend permission keys retain underscores. RoleResource normalizes display identifiers to those canonical backend keys. Applicable common prefixes are filtered against declared owner capabilities; HRM resource-specific extras deliberately retain applicable common prefixes. Unknown identifier collisions fail with an explicit override requirement. assignrolesuser, assignscopeuser, assignsuperadmin, scopeallrecords and inspectauthorization are separate grants. GrantManager rejects wrong guards, reserved-role escalation, unavailable capabilities and capabilities absent from the delegator.'
---

# IAM capabilities and Shield

## Permission discovery

`module.json` declares Shield identifiers and panel-owned custom abilities.
Central API pages and widgets reuse the manifest's `view_api` ability.
`permissions:generate` includes that panel-owned ability, while
`permissions:audit-access` checks it on the registered surfaces. Use
`permissions:generate --inventory-only` to inspect expected keys before
synchronizing grants.

## Role changes

IAM is the sole registered policy owner for both the configured Role model and the vendor base Role. Role creation needs create_role plus assign_roles_user; later permission changes need the role update policy. GrantManager reloads and locks the target before authorization, bounds role IDs and permission lists, preserves obsolete grants and invalidates the permission cache. Employee role assignment also requires the target employee update policy and record scope. Scope grants and shared pages re-evaluate current permissions.

ResourcePermissionNames 1.0.0 is a neutral naming contract implemented by IAM. Shield display identifiers remain collision-checked and colon-delimited. Backend names resolve against existing registered definitions: broker::company remains broker::company; organization_position remains organization_position. No rename/grant migration is performed by this mapping. Regression tests are present but deferred.
