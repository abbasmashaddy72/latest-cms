---
title: 'Base architecture'
description: 'Base is the neutral dependency floor of Insure360. Generic persistence primitives, geography, settings codecs, report primitives, reusable source tooling and public cross-owner contracts live here. Concrete business queries, subscription decisions, provider transport, panels and widget rendering remain with their owners.'
---

# Base architecture

ModuleDefinition represents structural metadata. ModuleRegistry contains one definition per installed module and validates required dependencies, optional declarations, conflicts, alias uniqueness, context compatibility and contribution collisions. It validates disabled modules too, so a cycle cannot be hidden by a status flag. Product composition validates the enabled installation before any module provider registers routes, commands or other executable surfaces.

Installation dependencies are distinct from the retained commercial-selection dependencies. installationOrder computes the full installation closure; resolve preserves commercial key expansion used by existing plans. Base, Filament, Tenant and Portal are not saleable module rows. This distinction avoids changing persisted plan identities or charging for infrastructure.

Modules contribute their existing permissions, migration paths, seeders and panel metadata through the single documented contribute hook. Contributions must agree with the manifest's commercial dependencies and occur once. Runtime decisions flow through ModuleAccess, implemented by Tenant using its existing subscription resolver. Actor permission remains a separate required gate.

Typed documentation, configuration, widget and executable-surface definitions contain no UI classes. Configuration metadata reuses SettingCodec. Widgets declare capability keys and permissions, not concrete query or rendering classes. The UI owner chooses presentation and verifies panel access.

The root application retains product composition, security middleware, panel/login adapters, product-specific labels and tested transport/namespace compatibility. The ownership inventory explains each remaining root source. Base does not import those application classes.

Read [flows](/docs/1.0/base-flows), [public contracts](/docs/1.0/base-developer-kt) and [operations](/docs/1.0/base-operations). These are canonical source pages; generated LaRecipe output is rebuilt from them.
