# Base usage index

Base owns generic contracts, shared persistence, reference geography, money/report primitives and source tooling. It does not own business entitlements, concrete provider transport or UI rendering.

The current canonical documentation is [the architecture overview](overview.md), [flows](flows.md), [public contracts and developer KT](/docs/1.0/base-developer-kt), [configuration](/docs/1.0/base-configuration), [permissions](permissions.md), [widgets](widgets.md), [operations](operations.md) and [testing](/docs/1.0/base-testing). Module Markdown is authoritative and generated LaRecipe pages are rebuilt from these sources.

Use the Base-owned module catalogue for structural metadata and its dependency graph. Runtime callers use neutral ports bound by Tenant/product composition, then separately enforce actor permission. Missing adapters fail closed. Typed settings/defaults remain in one grouped schema; optional diagnostics are lazy and off by default; mandatory audits use independent after-commit persistence.

See the module README and current execution report for verified scope, exact commands, compatibility conditions and environment limits. This source index supersedes the older mixed ownership description.
