---
title: "CMS permissions"
description: "Policies: BlockTypePolicy, CategoryPolicy, CollectionPolicy, MenuPolicy, NewsletterSubscriberPolicy, PagePolicy, PostPolicy."
---

# CMS permissions and record scope

Policies: `BlockTypePolicy`, `CategoryPolicy`, `CollectionPolicy`, `MenuPolicy`, `NewsletterSubscriberPolicy`, `PagePolicy`, `PostPolicy`. Existing/custom declaration sample: `create_block::type`, `create_category`, `create_collection`, `create_menu`, `create_newsletter::subscriber`, `create_page`, `create_post`, `delete_any_block::type`, `delete_any_category`, `delete_any_collection`, `delete_any_menu`, `delete_any_newsletter::subscriber`, `delete_any_page`, `delete_any_post`, `delete_block::type`, `delete_category`, `delete_collection`, `delete_menu`, `delete_newsletter::subscriber`, `delete_page`, `delete_post`, `update_block::type`, `update_category`, `update_collection`, `update_menu`, `update_newsletter::subscriber`, `update_page`, `update_post`, `view_any_block::type`, `view_any_category`. The generated module inventory contains the current full contributed list.

## Enforcement

Resolve an active actor in the intended central/tenant/portal guard, check module availability and the actual policy/action, then constrain the record query. Scope is separate from capability; a list permission does not authorize arbitrary records or related uploads. Recheck actor/record state at mutation time and after revocation.

## Acceptance

Exercise allowed and denied direct requests, forged IDs, stale roles, disabled modules and cross-context actors. Visual parity, all block schemas, cache/media isolation, history restoration and responsive accessibility remain pending. Public Blade renderers and their PHP View components have been removed. The remaining SmartImage service retains checked media transformations. Runtime parity and responsive acceptance tests are prepared for local execution and were not run during this delivery.
