---
title: "Filament operations"
description: "The operational owner is filament."
---

# Filament operations runbook

The operational owner is `filament`. Owners declare widget IDs, implementations, panels and permissions in module metadata. WidgetCatalogue resolves only eligible registered classes, and DashboardComposition validates preference mutations. Resource and page adapters recheck authenticated access on direct requests.

## Before a deployment

Read the final consolidation reports and the module migrations. Back up the affected central/tenant databases, validate the configured provider/worker/storage environment, and stage the applicable acceptance scenarios. Command inventory: `GenerateModulePolicies`, `UpdateBladeComponents`, `MakeExporterCommand`, `MakeImporterCommand`, `PruneReports`. A listed command is not authority to run it in production.

## Failure response

Identify release, tenant, actor, request/job and owned operation from sanitized evidence. Recheck availability and current permissions. Review uncertain external delivery or financial outcomes before replay; a retry is not proof of idempotency. Do not put secrets or customer documents in diagnostics.

## Current limitations

Direct Livewire revocation, layout injection, chart/filter isolation and all settings consumer gates remain pending. UI visibility is supplementary to service and policy authorization.

The deployment sequence and shared worker restart procedure are in the product operations runbook. Security audit retention remains owned by Security.
