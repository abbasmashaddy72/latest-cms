---
title: 'Filament widgets and dashboard integration'
description: 'Owned widget source inventory: none discovered. Declared IDs: none declared; candidate reconciliation remains open. Widgets are registered through the canonical module catalogue and resolved through the shared Filament dashboard composition.'
---

# Filament widgets and dashboard integration

## Backend scope

A widget must enforce actor, panel, module availability and permission on mount, hydration and data access. Query/filter/cache scope must match the actor and tenant, and unavailable/empty/error states must be truthful. Dashboard preferences accept registered IDs rather than arbitrary PHP classes.

## Native statistics and date filters

Use Filament 5 StatsOverviewWidget and Stat for every KPI card. StatisticsOverview presents precomputed metrics from an already authorized parent; it performs no independent domain queries. Report cards, AI credit balances, organization statistics and developer counters share this native presenter. Information/status panels remain ordinary components.

DateRangePicker defaults include the existing presets plus Current Financial Year and Last Financial Year. IndianFinancialYear computes April 1–March 31 using the application timezone at evaluation time. Explicit per-field presets and custom ranges remain available. Dashboard/report widgets, tables and exports must consume the same active date filter.

## Evidence

Current source inventory does not establish direct Livewire denial or count correctness. Direct Livewire revocation, layout injection, chart/filter isolation and all settings consumer gates remain pending. UI visibility is supplementary to service and policy authorization.

## Layout lifecycle

The catalogue permits preview independently from layout editing. manage_dashboard_layout controls save, reorder and reset. Reset deletes only the current user/panel preference and falls back to configured widget IDs. A stale or unknown schema falls back to defaults; disabled/revoked/unknown IDs are filtered before instantiation. The additive schema-version migration must be applied before layout writes. No permission or business data is modified. Acct contributes four concrete widgets; InCore contributes seventeen.

Use semantic native colors across light and dark themes: primary/info for volumes, success for available balances or healthy status, warning for pending work or consumption, danger for failures or exhausted balances, and gray for unavailable/neutral metrics. Dashboard filter tabs are centered above the shared date form, use content width and native `tabPanels(false)` / `contained(false)`. All offers comparison widgets only; old incompatible layouts fall back to comparison defaults while an explicitly empty saved layout stays empty.
