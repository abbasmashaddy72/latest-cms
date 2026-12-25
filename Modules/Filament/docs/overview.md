---
title: 'Filament: Reusable authorized resources, settings adapters, widget catalogue and dashboard layout'
description: 'Owners declare widget IDs, implementations, panels and permissions in module metadata. WidgetCatalogue resolves only eligible registered classes, and DashboardComposition validates preference mutations. Resource and page adapters recheck authenticated access on direct requests.'
---

# Filament: Reusable authorized resources, settings adapters, widget catalogue and dashboard layout

## Ownership

The canonical source is `Modules/Filament` and the module key is `filament`. Version metadata is `1.0.0`. Providers: `Modules\Filament\Providers\FilamentServiceProvider`. Hard requirements: base. Optional owners: none declared; inventory reconciliation remains required.

## Evidence boundary

Direct Livewire revocation, layout injection, chart/filter isolation and all settings consumer gates remain pending. UI visibility is supplementary to service and policy authorization.
