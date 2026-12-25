---
title: 'Base permissions and audit viewing'
description: 'Base itself grants no access to business operations. A backend consumer checks module availability and actor authorization independently. Default missing security adapters return unavailable or false. Hiding a navigation item never replaces a backend policy/Gate check.'
---

# Base permissions and audit viewing

The declared documentation abilities are view_documentation and view_documentation_operations. The central permission synchronizer creates missing registered permissions while preserving existing grants and clears scoped permission caches. It includes Base's neutral declarations; it never grants them automatically to an arbitrary user.

Documentation routes require a real central-authenticated actor. Internal source pages and whole-version search additionally require view_documentation and a local/development/testing environment. Operations pages require their declared operations permission; production navigation includes only operations pages. Tenant context and tenant-only actors cannot use this central docs route. Unknown paths fail closed, and source-map files stay outside public assets.

Base exposes no administrative Filament resource or invented business widget. Geography policies retain their existing resource permissions through the shared policy helper. Generic source/scaffold/format commands run in an operator-controlled console; they do not send messages, change role grants or bypass a web action's permission.

BaseModel model activity supports a protected shouldLogActivity boolean override. It excludes hidden attributes, encrypted casts and credential field names, submits only dirty changes and suppresses empty events. This optional model logging never disables mandatory action audits.

Mandatory audit records carry explicit tenant/actor/module/operation context and redacted changes. The existing activity viewer is protected by view_any_activity/view_activity. Mutation policies reject mandatory receipt rows, and bulk-delete paths are disabled. Routine activity retention commands exclude mandatory receipts and require a positive retention window; mandatory history requires a separately authorized retention decision, not a blanket diagnostic cleanup.

Generated modules declare owned non-resource permissions, inherit shared Shield prefixes through the optional resource template and must supply real policies/actions. The optional plugin checks compatible panel, runtime module availability and actor authorization before UI discovery. No example action or empty domain resource is registered as an implemented feature.
