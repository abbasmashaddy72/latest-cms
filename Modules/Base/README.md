# Base

Base owns reusable infrastructure. It has no dependency on concrete business modules, application classes or UI frameworks. It does not decide subscription meaning or supply an allow-all security fallback.

## Delivered interfaces

The canonical ModuleDefinition and ModuleRegistry represent all real modules, dependencies, aliases, versions, contexts and neutral documentation/configuration/widget/surface metadata. ManifestLoader validates the whole graph before executable providers register. Tenant supplies the runtime ModuleAccess adapter; product composition binds the existing authorization system through ActorAuthorizer.

ContextProvider returns an immutable ExecutionContext with an opaque tenant identity, actor identity and correlation fields. DiagnosticRecorder accepts lazy optional payload builders. AuditEmitter persists mandatory redacted records after commit, with an idempotency identity scoped by tenant, module, operation and caller key. Contract semantics and executable fakes are documented in [developer KT](../../resources/docs/1.0/base-developer-kt.md).

## Shared behavior

Grouped typed settings, encrypted secrets and scoped caches remain in Base; field rendering belongs to the UI adapter. Dynamic definitions/values retain their polymorphic persistence. Geographic identifiers remain stable and related tables share one optional reference connection, with enforced country/state/city integrity. Location history remains append-oriented with latest-location lookup.

Money uses checked minor units and the existing decimal helper. Spreadsheet primitives force formula-like untrusted strings to text while keeping numeric values and date serials numeric. BaseModel provides model-local activity opt-out and excludes hidden, encrypted and credential attributes; mandatory action audits remain independent.

## Sources and tools

- [Architecture and extension points](../../resources/docs/1.0/base-overview.md)
- [Flows and failure behavior](../../resources/docs/1.0/base-flows.md)
- [Public contracts, examples and developer KT](../../resources/docs/1.0/base-developer-kt.md)
- [Configuration and settings](../../resources/docs/1.0/base-configuration.md)
- [Permissions and audit viewing](../../resources/docs/1.0/base-permissions.md)
- [Neutral widget metadata](../../resources/docs/1.0/base-widgets.md)
- [Operations and retention](../../resources/docs/1.0/base-operations.md)
- [Testing and compatibility](../../resources/docs/1.0/base-testing.md)

The foundation:make-module command generates disabled owned infrastructure, manifests, Composer namespaces, provider, status command, permission declarations and discoverable tests. Optional UI templates remain in the UI owner. Generated source documentation deliberately fails validation until completed.

Use foundation:check for graph and common standards, foundation:docs for the private docs build, infrastructure:format for repeatable source formatting and base:geography:init for an explicitly configured fresh reference database. No generator creates business records, changes grants or enables a module automatically.

## Maintainer and operator reference

**Purpose:** Shared infrastructure, foundation contracts and geography. **Execution contexts:** `central`, `tenant`. The `requires`, `dependencies` and `optional` relationships are defined in `module.json`; optional modules are never a substitute for authorization or tenant-context checks.

**Configuration files:** `config/config.php`, `config/diagnostics.php`, `config/excel.php`, `config/laravellocalization.php`, `config/module_migrations.php`

**Module route files:** No module-level PHP routes declared under `routes/`.

**Relevant Artisan commands (discoverable in this snapshot):**

- `php artisan base:geography:init --help` — inspect parameters, tenant selection and write effects before invoking.
- `php artisan activitylog:clean --help` — inspect parameters, tenant selection and write effects before invoking.

**Integration and safety:** `base:geography:init --seed` is a compatibility flag. Composer verifies the bundled geography snapshot before Artisan. Run `composer geography:install` to verify or repair it independently. Configuration files represent code defaults; deployment credentials and runtime secrets must remain outside Git. Use `php artisan list` and each command's `--help` after installing dependencies. [Geography operations](../../resources/docs/1.0/base-operations.md#geography-release-artifact).

## Module wiring

| Relationship | Declared modules |
| --- | --- |
| Required infrastructure (`requires`) | None |
| Domain dependencies (`dependencies`) | None |
| Optional integrations (`optional`) | None |
| Execution contexts (`contexts`) | `central`, `tenant` |
