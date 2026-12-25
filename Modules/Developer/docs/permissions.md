---
title: 'Developer permissions and audiences'
description: 'Every Developer UI/query/action is central and internal. DeveloperAccess requires active current CentralUser, enabled module and current permission. Tenant users, customers/sub-agents and anonymous readers are denied. IssuePolicy protects Resource reads; services repeat server checks rather than trusting buttons.'
---

# Developer permissions and audiences

| Permission | Surface |
|---|---|
| view_developer | Incidents/manual explanations, Operations and ModuleInspector |
| view_horizon / view_pulse | Direct guarded package surfaces; current central account and enabled Developer required |
| manage_horizon | Separately guarded, confirmed failed-job retry from HorizonMonitor; grants no broader queue or Horizon access |
| manage_developer_issues | Locked remediation transition and reviewed AI disposition |
| analyze_developer_issue | Bounded AI request; rechecked before saving provider result |
| manage_developer_diagnostics | Audited temporary global/category override; deployment opt-in and expiry required |
| manage_developer_retention | Bounded retention review; audit intent required |
| widget_EngineeringOverview plus view_developer | Catalogue widget and direct data query |
| view_architecture_compliance / manage_architecture_findings | Existing source compliance/report review |
| view_security_findings / analyze_security_findings | Security-owned evidence rendered by SecurityExplanation |
| view_documentation | Classified internal docs in local/development/testing |
| view_documentation_operations | Separately classified operations docs in production |

Permission generation creates declarations; no automatic grants. Backend access is independent of commercial module state. Raw evidence/search/direct docs URLs follow the same gate and audience. Unknown pages or unpublished versions deny. LaRecipe production whole-version internal search is denied; rendering sanitization and private source paths stay within their existing owned adapters.

CLI deployment/profile/retention commands require central enabled context and deliberate execution flags for mutation; authenticated server operators own console execution. They do not inherit public UI access. Acceptance across direct actions, stale caches and revocation remains deferred.
