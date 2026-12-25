# Website & Content

Public pages, posts, categories, reusable sections, the plan catalogue and the human-readable sitemap use the Vue 3 application mounted by `resources/views/app.blade.php`. Tailwind CSS 4 builds `resources/assets/css/vue.css`.

Filament remains the administration layer. The primary workflow is Page → Section → Block → selected Collections, manual content or approved public CMS model sources. Block Types are a code-maintained registry.

Editors save independent drafts. Publishing explicitly replaces the public aggregate. History restoration creates a draft. The floating Live Preview uses current unsaved form values, the same Vue components and private staged media. It disables link navigation and submissions.

Website Settings has Website, Contact, Theme, Typography, Header, Footer, Navigation, SEO and Advanced tabs. Contact uses the shared Filament OpenStreetMap picker. FontEnum is the supplied Bunny catalogue. VisualControls defines bounded numeric ranges for storage, sliders and rendering.

Forms use encrypted submissions, server validation, a single-use signed proof challenge, honeypot and throttling. Configure recipients for queued Email, Database or Both notifications. Use the existing Comms EmailSettings transport and a queue worker listening on `notifications`.

Follow the [data preservation runbook](../../docs/deployment/DATA_PRESERVATION_AUDIT.md) for existing installations. Use disposable databases for fresh-install and reset checks.

The [CMS testing guide](../../resources/docs/1.0/cms-testing.md) describes the PHPUnit, Vue and browser suites and their fixture requirements.

## Maintainer and operator reference

**Purpose:** Vue public site and Filament page/section/block administration. **Execution contexts:** `central`, `tenant`. The `requires`, `dependencies` and `optional` relationships are defined in `module.json`; optional modules are never a substitute for authorization or tenant-context checks.

**Configuration files:** `config/block-contracts.php`, `config/config.php`, `config/diagnostics.php`, `config/cookie-consent.php`

**Module route files:** `routes/web.php`

**Relevant Artisan commands (discoverable in this snapshot):**

- `php artisan cms:publish-due --help` — inspect parameters, tenant selection and write effects before invoking.
- `php artisan cms:prune-image-variants --help` — inspect parameters, tenant selection and write effects before invoking.

**Integration and safety:** Public Vue assets require a successful Vite build. The CMS publication and rendition-prune commands are state-changing; prune defaults to preview. Configuration files represent code defaults; deployment credentials and runtime secrets must remain outside Git. Use `php artisan list` and each command's `--help` after installing dependencies. File names and manifests were checked statically; no Artisan commands, migrations, seeders or tests were executed for this documentation change.

## Module wiring

| Relationship | Declared modules |
| --- | --- |
| Required infrastructure (`requires`) | `base`, `filament`, `tenant` |
| Domain dependencies (`dependencies`) | `iam` |
| Optional integrations (`optional`) | `security` |
| Execution contexts (`contexts`) | `central`, `tenant` |
