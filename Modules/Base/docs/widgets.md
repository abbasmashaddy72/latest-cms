---
title: 'Base widget contribution contract'
description: 'Base owns neutral metadata rather than dashboard rendering. WidgetDefinition carries a stable key, label, capability key, permission list, supported panels, filter keys, size, refresh interval, cache interval and semantic version. Registration is optional and does not place a widget on a dashboard.'
---

# Base widget contribution contract

Definitions require explicit permissions and panels. Invalid or unprotected metadata is rejected, and duplicate widget keys across the complete module catalogue fail validation. The definition contains no UI class, business query, authenticated model or provider-specific payload.

The UI owner resolves a capability to its owned widget/query adapter, applies the module availability gate and actor permission, selects the correct central/tenant connection and scopes business records. Cache keys must include the applicable tenant and authorized filters; a metadata cache interval is not permission to share records between tenants.

Base has no meaningful business dashboard metric at this checkpoint. It registers no fabricated insurance, financial, manager-report or tenant-usage widget. Foundation status is available through operator commands and execution evidence. Modules with actual metrics can contribute metadata later through the same structural contract, independently of final dashboard placement.

Fixture tests demonstrate a protected central widget, strict validation and contribution preservation without loading any UI framework. Optional generated UI plugin/resource templates remain owned by the UI module and enforce permission and availability separately.
