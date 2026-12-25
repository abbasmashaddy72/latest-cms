---
title: 'IAM authorization flows'
description: 'A server entry point resolves the initialized tenant, checks ActorBoundary, checks module availability and an explicit registered capability, then applies the record scope and domain invariants. OrganizationPositionPolicy delegates to AuthorizationEvaluator; every alternative permission still requires the same RecordVisibility decision. AuthorizedBatch locks and authorizes every fresh row before invoking its callback in one owning database transaction. A forged row rejects the complete batch. AuthorizeRecordMutation repeats authorization at job execution; its owner-bound mutation port never serializes executable callbacks.'
---

# IAM authorization flows
