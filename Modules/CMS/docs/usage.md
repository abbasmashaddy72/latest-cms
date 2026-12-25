---
title: 'CMS editorial guide'
description: "Use the CMS panel on the website's own domain. Website settings and content belong to the current central or tenant context. An inactive, disabled or unentitled website returns 404; CMS actions also require current actor permissions."
---

# CMS editorial guide

## Review and publish

Create a draft, choose section blocks and active collection content, and save. The saved-content preview link expires after 15 minutes, is bound to your actor, website host, content ID and saved revision, and stops working after another save. The inline editor preview also rechecks current create/update authority. Preview pages are private and noindex.

Version history captures the current locked record, sections, SEO and page hero. Restoring a version creates a draft and clears dates, schedule owner, generation and publishing errors. It restores owned child records rather than accepting historical owner IDs. Review all media before publishing: history records references, but does not preserve physically deleted originals or recreate historic shared collections.

Choose publication dates in the website's editorial timezone. A future publish date keeps content private until the scheduled owner applies the change. An expired publish/unpublish window is unpublished without first publishing. Each schedule has a generation key and immutable outcomes. A failed or denied schedule pauses for review; use **Review failed schedule**, review dates/content and enter a reason. Recovery creates a new generation owned by the current authorized editor. It does not restore a revoked user's authority.

## Blocks and reusable sections

The 16 block types are defined in `config/block-contracts.php`; the editor and renderer use that catalogue. Each saved block has schema version 1. Legacy ratios and CMS model names have adapters; future versions and non-CMS models are rejected. Up to 20 blocks and 50 collection items are supported per section. Public model sources supply only published pages, posts or categories and are available only for compatible text/card/tab blocks.

Create reusable header, footer, contact, social, CTA or content sections in **Reusable sections**. Save and review a draft, then publish. Select published reusable content on a page section; nested references are rejected. Each reusable item contains at most five sections. Website settings can select a published reusable header/footer ID. Shared updates affect every referencing page when published; schedule a draft review when that scope matters.

Tabs support keyboard arrows, Home and End. Without JavaScript, their links and all content remain readable. Video and maps use approved HTTPS providers and load after the visitor chooses to connect. Icons use an owned allowlist. Gallery links open an authorized rendition. Download buttons serve PDF files through the same current publication/actor boundary.

## Appearance, SEO and media

Website settings own header/footer type, solid/glass appearance, opacity, blur and corner radius. Glass opacity is at least 0.88; form and rich-content surfaces stay solid. Small screens, reduced-transparency/high-contrast preferences and unsupported blur use solid surfaces. Reduced-motion mode disables transitions and autoplay is not used.

Site title/description and indexing have defaults; per-record SEO can override title, description, indexing, OG image and a same-website canonical path. JSON-LD is encoded server-side. The XML sitemap contains published, indexable pages/posts/categories in 200-record chunks. Robots instructions exclude administrative and preview paths. Robots rules are indexing hints; authorization remains mandatory.

New CMS originals use the configured private media disk. Uploads have generated filenames, bounded types/sizes and Security validation. PDF uploads require a clean scanner result; failure quarantines/rejects the upload. Historic files on a public disk still require an operator migration and public-path revocation. Never treat a changed URL as revocation of a previously public object.

## Diagnostics

The publishing widget shows authorized draft/review, scheduled and failed counts. It also samples the first 100 authorized sections/media records for broken types/versions or missing originals. A zero sample is not a complete inventory. Failures enqueue a minimal Comms notice to the active, currently authorized schedule owner and configured operators when Comms is available. Delivery failure remains separate from the content transaction. Review paused schedules in the CMS even when notice delivery is unavailable.

These workflows have source checks only at this checkpoint. Native database, browser, scanner, queue, storage and client visual acceptance remain deferred.
