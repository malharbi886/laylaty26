# Authorized Persistent Inbox — Standalone SaaS Demo

## Added
`src/DemoAuthorizedInbox.php` is a framework-independent **test harness**, combining:
- `SaasTenantDirectory`: simulated company membership, user permissions, tenant suspension;
- `SubscriptionEntitlement`: simulated subscription expiry and feature access;
- `DemoPersistentInbox`: local file-backed conversation state/version persistence;
- `ConversationStateMachine`: valid AI/human status transitions.

The test file `tests/demo_authorized_inbox_test.php` covers membership, expired plans,
read-only staff, cross-tenant access, AI reply handoff, optimistic version protection,
and persistence between file-store instances.

Run:
```sh
php laylaty-ai/saas/tests/demo_authorized_inbox_test.php
```

## Security limitations — do not expose this to the internet
This is **not an authenticated application**. The `userId` and `tenantId` parameters
are passed by a caller, so a public HTTP endpoint must never accept them as proof
of identity. A production API must first authenticate the user via a verified
server session/token and derive organization membership from trusted database
records. The `trustedResponse` callback also requires a real tenant-scoped,
approved knowledge source; here it is only a test seam.

This does not supply account registration, login, a deployed database, a real
language model, a WhatsApp integration, encryption, atomic cross-service delivery
or production-grade tenant isolation. The local file lock protects a single
host's demo file only. Never put real customer data into the demo files.

## Next integration gates
1. Inspect actual Laravel application source or start a separate Laravel app.
2. Implement verified sessions, password security, MFA where required,
   membership-backed access and full tenant filtering in MySQL.
3. Add transactional messages, queue/outbox, encryption, audit trails,
   usage metering and privacy/retention controls.
4. Deploy to a separate test environment and run multi-tenant end-to-end tests.

## Data preservation
The prior 17 store scenario fixtures and all earlier synthetic accounts/conversations
remain intact in their GitHub paths. Do not delete or overwrite them without
the user's explicit request. No production migrations or live integrations were run.
