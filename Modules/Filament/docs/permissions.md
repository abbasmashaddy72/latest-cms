---
title: 'Filament permissions and record scope'
description: 'Policies: ActivityPolicy, AuthenticationLogPolicy, RolePolicy. Existing/custom declaration sample: pageWidgetCatalogue, managedashboardlayout. The generated module inventory contains the current full contributed list.'
---

# Filament permissions and record scope

## Enforcement

Resolve an active actor in the intended central/tenant/portal guard, check module availability and the actual policy/action, then constrain the record query. Scope is separate from capability; a list permission does not authorize arbitrary records or related uploads. Recheck actor/record state at mutation time and after revocation.

## Acceptance

Exercise allowed and denied direct requests, forged IDs, stale roles, disabled modules and cross-context actors. Direct Livewire revocation, layout injection, chart/filter isolation and all settings consumer gates remain pending. UI visibility is supplementary to service and policy authorization.
