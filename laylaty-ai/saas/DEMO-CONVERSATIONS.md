# SaaS Demo Conversation Workspace

This **standalone in-memory demonstration** combines:
- explicit tenant memberships and permissions (`SaasTenantDirectory`);
- trial/subscription entitlement checks (`SubscriptionEntitlement`);
- conversation lifecycle (`ConversationStateMachine`);
- tenant-scoped inbox reads, AI replies from a trusted callback, and handoff to a human (`DemoConversationWorkspace`).

## Run
```bash
php laylaty-ai/saas/tests/demo_conversation_workspace_test.php
```
Expected for this version: **26 assertions passed**, testing separate tenants, inactive memberships, expired subscription, handoff safety, invalid messages and denial of unauthorized reads/writes.

## Scope / non-production warning
These files do NOT create real accounts, authenticate users, provide HTTP endpoints, persist messages, connect to WhatsApp, or send real messages. All identifiers are fabricated test identities. The demo has no database transactions or concurrent send protection.

A real implementation must:
1. Resolve the authenticated user from a secure server session/token — never from caller-supplied IDs.
2. Scope every DB SELECT/INSERT/UPDATE and knowledge retrieval by verified tenant ID and resource ownership.
3. Ensure approved response retrieval and its source provenance are tenant-scoped, versioned, reviewed and checked for correctness. A callback alone is **not sufficient** to prove the response is accurate.
4. Enforce subscription usage limits with atomic DB counters; reject expired/disabled plans.
5. Serialize status transitions and message dispatch in transactions. Recheck ownership at the point of sending.
6. Deliver via persistent outbox/idempotency and verified provider credentials; never reuse another tenant's access token.
7. Add dedicated production audit/privacy/security/end-to-end tests before deployment.

**Retention:** Preserve all existing synthetic fixtures and scenario files until the owner explicitly requests otherwise; this work creates a new demo module and does not modify or delete any existing fixture.
