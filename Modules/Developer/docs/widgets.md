---
title: 'Developer widgets'
description: 'EngineeringOverview is registered as developerengineeringoverview, central only, with widgetEngineeringOverview and viewdeveloper. It is available to the shared widget catalogue without forced placement on every dashboard.'
---

# Developer widgets

The class uses HasWidgetShield through AuthorizesWidget. Current module/panel/actor authorization is checked on mount, hydration and getStats before the query. DeveloperAccess rejects external/tenant actors and reloads current grants. One central SQL aggregate counts unresolved incidents, unresolved critical incidents and unresolved performance threshold records; fixed/ignored are excluded. These are persisted incident counts, not live queue capacity.

No polling, AI, storage write or health network probe occurs on widget render. Missing storage renders Unavailable rather than zero. Filter semantics are the same active-state predicate used for these totals; no currency metric is invented. Operations provides guarded detailed health and incident pages.

Add catalogue ID developer_engineering_overview through the shared authorized dashboard composition and give the two permissions deliberately; permission catalogue generation grants nothing. Browser placement/revocation, direct Livewire denial, aggregate correctness and bounded query acceptance remain unrun. Additional dedicated latency/AI/documentation freshness widget families remain open.
