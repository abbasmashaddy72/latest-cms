---
title: "CMS overview"
description: "Editors save drafts, capture versions, preview unsaved form state in the floating Vue modal or open an expiring actor-bound saved preview, then publish or schedule a permission-rechecked change."
---

# CMS: Published website content, section blocks and owned media rendering

Editors save drafts, capture versions, preview unsaved form state in the floating Vue modal or open an expiring actor-bound saved preview, then publish or schedule a permission-rechecked change. Public routes query published content. SmartImage serves bounded responsive WebP variants only for published/authorized media.

## Ownership

The canonical source is `Modules/CMS` and the module key is `cms`. Version metadata is `1.0.0`. Providers: `Modules\CMS\Providers\CMSServiceProvider`. Hard requirements: base, filament, tenant, iam. Optional owners: none declared; inventory reconciliation remains required.

## Evidence boundary

Visual parity, all block schemas, cache/media isolation, history restoration and responsive accessibility remain pending. Public Blade renderers and their PHP View components have been removed. The remaining SmartImage service retains checked media transformations. Runtime parity and responsive acceptance tests are prepared for local execution and were not run during this delivery.
