# Independent Customer-Service AI SaaS — Architecture Baseline

**Approved product direction (2026-11-17):** a standalone centralized, multi-tenant SaaS for companies and stores in any industry. **Not** an internal Laylaty Platform product. Former Laylaty integration becomes an optional future external connector only.

## Tenancy
- Organization/tenant is the billing and security boundary.
- Users can belong to multiple organizations only through explicit membership records.
- Never trust a tenant ID supplied in a request without matching server-side session identity and membership.
- Every customer, conversation, message, knowledge item, tool credential, agent config, subscription, invoice, audit and usage record is tenant-scoped.
- Protect reads, mutations, background jobs, search/retrieval and tool execution. Prefer DB-enforced tenant isolation, deny-by-default authorization and cross-tenant tests.
- Separate platform-admin authorization from customer organization roles; audit any support access.

## Core modules
1. Auth + identity + MFA + memberships + RBAC
2. Tenants + subscription entitlements + usage metering
3. Customer inbox + human handoff + conversation lifecycle
4. Per-tenant agent instructions + approved knowledge + reply accuracy guard
5. WhatsApp Cloud API provider integration; later website chat and other channels
6. Customer/service catalog + external integrations with scoped permission gates
7. Audit, monitoring, retention/privacy operations

## Initial autonomous behavior
Only answer supported store information and draft review requests. Do not automatically execute payment, refund, final booking, pricing change or other high-impact operations. Require explicit trusted confirmation and idempotent, auditable execution as needed.

## Existing repo and preservation
- All prior simulated store conversations, old Laylaty fixtures and tests stay intact for regression and migration purposes until the user explicitly requests deletion.
- Existing `laylaty-ai/foundation` namespace is legacy implementation scaffolding; it is not product branding and is not integrated with a live Laravel app.
- New neutral core lives under `laylaty-ai/saas/` for now, to avoid destructive changes.
- The existing binary application ZIP has not been inspected. Do not claim Laravel integration or live accounts.
- Do not run migrations or deploy/connect live communication or payments without safe inspection and authorization.

## Test and implementation status
`saas/src/SaasTenantDirectory.php`: in-memory membership and tenant authorization contract.
`saas/src/SubscriptionEntitlement.php`: pure entitlement and quota preflight rules.
`saas/tests/saas_tenant_test.php`: 18 local CLI test assertions.
These components are **not** a deployed SaaS, a real auth server, a billing service, or an atomic usage-metering system.

## Remaining before production
Persist all entities with proper constraints, add authenticating endpoints and account lifecycle,
implement DB-scoped queries and worker execution, enforce usage limits atomically,
collect compliant billing data and subscription state from trusted payment events,
integrate live channels only after opt-in, verify end-to-end isolation and resilience.
