---
title: 'Security lifecycle and notification flows'
description: 'Privileged mutation writes an immutable central attempt before changing business state; an unavailable audit store rejects the mutation. Successful completion is captured with the original actor/tenant snapshot and emitted only after the owning transaction commits. A rollback retains an attempt but emits no completion. Critical impersonation, role/permission, password, tenant deletion and financial changes notify affected actors and authorized central security operators using idempotent private database notifications. There is no external message transport in this phase. Informational health, manual explanation and routine operational events default Off; security:digest supports explicit opt-in Digest delivery with scoped counts, dry-run and a per-day/tenant/actor receipt; diagnostics never disable mandatory protection or audit.'
---

# Security lifecycle and notification flows
