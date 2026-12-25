# Filament: Reusable Filament infrastructure

Generic maps, camera capture, settings field generation, curated theme cards, table preferences, macros, page help and private report downloads live here. Business resources, pages and import/export mappings remain in their modules.

HasDashboardDateFilters supplies validated date-range UI, reset state and a translated heading. Business pages contribute additional fields/reset values/subheadings through protected methods; the generic concern has no account or insurance dependency.

## Ownership and dependencies

Filament depends on Base, never on Tenant or business implementations. SettingsRegistry, ThemeRegistry and PageHelpRegistry are extension APIs. Base owns persistence and generic Excel concerns; Filament owns components and classes that import Filament actions.

| Composer dependency | Constraint |
| --- | --- |
| `php` | `^8.2` |
| `filament/filament` | `^5.0` |
| `guava/filament-icon-picker` | `^5.0` |
| `laravel/framework` | `^13.0` |
| `malzariey/filament-daterangepicker-filter` | `^5.0` |
| `solution-forest/filament-simplelightbox` | `^1.0` |
| `yebor974/filament-renew-password` | `^3.0` |
| `ysfkaya/filament-phone-input` | `^4.0` |

Module PSR-4 namespaces are owned by the module Composer manifests and merged by the configured Composer merge plugin. The root Composer autoload retains application/framework mappings only; keep the pinned lockfile until a locked Composer install is validated. Providers listed in `module.json` register model policies alongside their owning models. Installation/availability and user permission are separate checks.

## Operational setup

Publish the Leaflet assets once and build application assets. Register settings sections and developer-owned Markdown help. Use Shield checks on pages/widgets and model policies on resources; hiding an action alone does not authorize it.

## Models and UI

Models: `GeneratedReport`, `SavedTableFilter`.

The page information button displays the developer-owned workflow guide. Resource/page actions are available only when the current role, module and record policy allow them. Readonly presentation is not an authorization boundary.

## Components and assets

OpenStreetMapPicker handles marker/GPS/coordinates/search/address/accuracy/zoom/state/validation independently of any business record. LocationMap displays prepared captures. TakePicture handles capture, preview, retake, camera switching and cleanup. GPS/camera require browser permissions and a secure context; denial appears in the component state. CRM specializes meeting behavior outside this module. Leaflet is registered once from module assets and public vendor files.

## Settings, themes and help

SettingsFieldFactory interprets Base definitions into TextInput, Toggle, numeric fields, Select, DatePicker and DateTimePicker. SettingsRegistry accepts SettingsSection contributions with optional custom fields, order and availability. SettingsPage resolves sections, validates on the server and saves within the current connection transaction.

ThemeRegistry owns controlled presets; tenants persist only `theme_key`. ThemePicker renders radio cards in light/dark appearances. Token registration is developer-owned and accepts known color values, not arbitrary CSS. PageHelpRegistry renders developer Markdown with raw HTML stripped and unsafe links disabled. Specific page guides take precedence over module workflow guides.

`ModalData` stores bounded display data for five minutes under a user/guard/tenant-scoped key. `KeyValueModal` accepts only the returned UUID; locked state and each hydration recheck ownership, expiry and source-widget permission. Compute business data in its authorized widget and dispatch the token. Never serialize a closure into a browser request. The generic modal uses the native Filament modal and the recursive escaped view is Filament-owned; the former global polling endpoint is removed.

## Tables, permissions and exports

SavedTableFilter are UI persistence models and remain here. Macro/default providers only register generic behavior; application panels own panel choices. AuthorizesPage and AuthorizesWidget check direct mounting and hydration. Resources use their model policy and module checks.

GeneratedReport stores UUID metadata, owner, scope, permission, private disk path and expiry. DownloadReport rechecks scope, requester and permission. QueuedReport jobs reinitialize the tenant and recheck permissions before generation. `reports:prune --dry-run` reviews expiry cleanup in the current context; Tenant supplies the cross-tenant command. A failed file deletion preserves metadata for retry. Business imports/exports stay selective rather than being attached to every resource.

## Migrations, data and seeders

- `database/migrations`: 7 schema files.

Root module migrations are central or shared schemas; tenant-only schemas are under `database/migrations/tenant`. Shared schemas have one source that is also included in tenant provisioning. Fresh consolidated schemas replace historical alter/backfill sequences. **This branch targets fresh installations and must not be migrated over a live legacy database.** See [Installation and migration guide](../../resources/docs/1.0/installation.md#configure-and-initialize-a-fresh-local-central-environment). Seeders should upsert stable master IDs, record completion and remain retryable.

Commands: `add:position`, `blade:update-components`, `generate:module-policies`, `make:custom-filament-exporter`, `make:custom-filament-importer`, `reports:prune`. Run `php artisan COMMAND --help` before use.

## Configuration, assets and translations

Module technical configuration belongs in `config/`; runtime editable preferences belong in typed Settings. Routes, views, assets and translations remain with their functionality. Use `filament-infrastructure::...` for this module's labels and views, avoiding the upstream `filament::...` namespace. Do not duplicate filesystem/mail/queue package configuration in a settings group. Keep secrets out of the archive and source control. The complete application deployment requires PHP 8.3+.

## Testing and verification

Related module-owned suites:

- `tests/Feature/DownloadAuthorityTest.php`
- `tests/Feature/ExportStorageBoundaryTest.php`
- `tests/Feature/FilamentInfrastructureTest.php`
- `tests/Feature/MailLogAccessTest.php`
- `tests/Feature/ModalDataTest.php`

Run only the changed backend case with `composer test:parallel -- --filter=ClassName::test_method`; see the central testing guide for module/file selection and safe database prerequisites. PHP tests verify the covered service/database/permission behavior, not every business workflow. The included browser harnesses still require a working Chromium; a runtime Chromium/Filament browser launch has not been verified from this archive. Physical devices and real payment/database/cache/worker/storage/communication services require staging verification. See [Backend testing and verification guide](../../resources/docs/1.0/testing.md) for current evidence and limits. The current application requires PHP 8.5; this README is not a production-release assertion.

## Maintainer and operator reference

**Purpose:** Reusable panels, widgets, imports/exports and UI foundations. **Execution contexts:** `central`, `tenant`. The `requires`, `dependencies` and `optional` relationships are defined in `module.json`; optional modules are never a substitute for authorization or tenant-context checks.

**Configuration files:** `config/config.php`, `config/diagnostics.php`

**Module route files:** No module-level PHP routes declared under `routes/`.

**Relevant Artisan commands (discoverable in this snapshot):**

- `php artisan reports:prune --help` — inspect parameters, tenant selection and write effects before invoking.
- `php artisan make:custom-filament-importer --help` — inspect parameters, tenant selection and write effects before invoking.
- `php artisan make:custom-filament-exporter --help` — inspect parameters, tenant selection and write effects before invoking.

**Integration and safety:** Vendor public assets may need explicit `composer assets:publish:filament` after installing PHP dependencies. Configuration files represent code defaults; deployment credentials and runtime secrets must remain outside Git. Use `php artisan list` and each command's `--help` after installing dependencies. File names and manifests were checked statically; no Artisan commands, migrations, seeders or tests were executed for this documentation change.

## Module wiring

| Relationship | Declared modules |
| --- | --- |
| Required infrastructure (`requires`) | `base` |
| Domain dependencies (`dependencies`) | None |
| Optional integrations (`optional`) | None |
| Execution contexts (`contexts`) | `central`, `tenant` |


Local Livewire error snapshots retain encrypted original responses and request/Client provenance. New snapshot links use the configured Central origin and a relative Laravel signature. The snapshot reader is local-only, Central-host-only and requires Developer access; Tenant hosts return 404. Central-origin evidence remains restricted to its original owner. A Client-origin snapshot is available to an authorized Central developer through its signed link. Previously issued host-bound links must be regenerated rather than moved between domains.
