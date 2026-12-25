# Security

Security is non-commercial infrastructure. It owns rate/IP policy, trusted-proxy and response headers, reusable input safety, central immutable security events, impersonation leases and incident visibility. IAM continues to own identity and grants; Tenant continues to own availability and context. Existing root firewall, header, proxy and IP model names are compatibility adapters expiring at 2.0. Core protection fails closed when disabled, malformed or unable to access its rate or audit stores. The public security health response exposes readiness booleans without private incidents or exception details.

Canonical sources are in docs/. Run the owned native contract suite and foundation:docs --check before accepting a change. Public interfaces are versioned 1.0; root adapters preserve the inherited application surface.

## Maintainer and operator reference

**Purpose:** Firewall, HTTP/request safety, audit events and incident monitoring. **Execution contexts:** `central`, `tenant`. The `requires`, `dependencies` and `optional` relationships are defined in `module.json`; optional modules are never a substitute for authorization or tenant-context checks.

**Configuration files:** `config/config.php`, `config/diagnostics.php`, `config/filament-activitylog.php`, `config/firewall.php`, `config/geoip.php`, `config/permissions.php`, `config/sentry.php`

**Module route files:** No module-level PHP routes declared under `routes/`.

**Relevant Artisan commands (discoverable in this snapshot):**

- `php artisan security:status --help` — inspect parameters, tenant selection and write effects before invoking.
- `php artisan security:digest --help` — inspect parameters, tenant selection and write effects before invoking.
- `php artisan security:prune --help` — inspect parameters, tenant selection and write effects before invoking.

**Integration and safety:** Preview retention changes; security controls should not fail open on missing storage or disabled optional UI. Configuration files represent code defaults; deployment credentials and runtime secrets must remain outside Git. Use `php artisan list` and each command's `--help` after installing dependencies. File names and manifests were checked statically; no Artisan commands, migrations, seeders or tests were executed for this documentation change.

## Module wiring

| Relationship | Declared modules |
| --- | --- |
| Required infrastructure (`requires`) | `base`, `tenant` |
| Domain dependencies (`dependencies`) | None |
| Optional integrations (`optional`) | None |
| Execution contexts (`contexts`) | `central`, `tenant` |
