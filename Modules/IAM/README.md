# IAM

IAM owns central and tenant identities, roles, declared capabilities, account setup and reset brokers. Tenant owns commercial module availability; Security owns request protection and mandatory privileged audit. A role cannot purchase, enable or provision a module. ActorBoundary freezes a retrieved tenant identity and rejects retained actors/records after context changes. User list SQL and record policy checks use UserVisibility. No email address or role name implicitly bypasses authorization.

Canonical sources are in docs/. Run the owned native contract suite and foundation:docs --check before accepting a change. Public interfaces are versioned 1.0; root adapters preserve the inherited application surface.

## Maintainer and operator reference

**Purpose:** Identity, roles, permissions and central/tenant access checks. **Execution contexts:** `central`, `tenant`. The `requires`, `dependencies` and `optional` relationships are defined in `module.json`; optional modules are never a substitute for authorization or tenant-context checks.

**Configuration files:** `config/authentication-log.php`, `config/config.php`, `config/diagnostics.php`, `config/filament-authentication-log.php`

**Module route files:** No module-level PHP routes declared under `routes/`.

**Relevant Artisan commands (discoverable in this snapshot):**

- `php artisan permissions:generate --help` — inspect parameters, tenant selection and write effects before invoking.
- `php artisan permissions:audit-access --help` — inspect parameters, tenant selection and write effects before invoking.
- `php artisan iam:recover-account-setup --help` — inspect parameters, tenant selection and write effects before invoking.

**Integration and safety:** Permission generation is independent of module availability; preview first and use `--override` only with a reviewed rollback. Configuration files represent code defaults; deployment credentials and runtime secrets must remain outside Git. Use `php artisan list` and each command's `--help` after installing dependencies. File names and manifests were checked statically; no Artisan commands, migrations, seeders or tests were executed for this documentation change.

## Module wiring

| Relationship | Declared modules |
| --- | --- |
| Required infrastructure (`requires`) | `base`, `filament`, `tenant` |
| Domain dependencies (`dependencies`) | None |
| Optional integrations (`optional`) | None |
| Execution contexts (`contexts`) | `central`, `tenant` |
