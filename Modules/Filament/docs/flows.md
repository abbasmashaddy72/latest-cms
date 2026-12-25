---
title: "Filament flows"
description: "Owners declare widget IDs, implementations, panels and permissions in module metadata."
---

# Filament flows

Owners declare widget IDs, implementations, panels and permissions in module metadata. WidgetCatalogue resolves only eligible registered classes, and DashboardComposition validates preference mutations. Resource and page adapters recheck authenticated access on direct requests.

## Entry and authorization

Start in the declared panel/context and resolve the active actor before loading a mutable record. Module availability is evaluated in that context. Inspect the owned policy and application action before accepting a direct form, Livewire, export or job operation. Current policy inventory: `ActivityPolicy`, `AuthenticationLogPolicy`, `RolePolicy`.

## Result and failure handling

Persist the domain change using its owned transaction boundary. Consumer work uses the registered contracts/events; a delivery or diagnostic failure must remain separate from the committed domain result. Current actions: `ExportCsv`, `XlsxDownloader`, `ImportCsv`, `NextAction`, `PreviousAction`, `EditSavedFiltersAction`, `SaveCurrentFiltersAction`. Current services: none discovered.

## Open verification

Direct Livewire revocation, layout injection, chart/filter isolation and all settings consumer gates remain pending. UI visibility is supplementary to service and policy authorization.
