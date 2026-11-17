# NABEEH AI — independent product foundation

**Product:** نبيه | NABEEH AI — an independent, multi-tenant AI customer-service SaaS for merchants and companies. Laylaty stores are its **first pilot connector**, not its database, user system, deployment, or permanent only audience.

## Non-negotiable separation
- Nabeeh has its own deployment, authentication, database, tenant identities, secrets, subscriptions, usage ledger and audit logs.
- Laylaty integration is a replaceable connector: **Nabeeh tenant ID != Laylaty store ID**.
- The Laylaty connector receives only server-verified, merchant-consented, read-only information.
- No direct SQL/database access from Nabeeh to Laylaty; no shared session cookies; no exposed merchant secrets.
- A per-tenant authorization boundary applies to lookup, vector retrieval, messages, logs, jobs, and tool executions.
- Protect real data under applicable Saudi PDPL and data-transfer requirements. Provider/region choices must pass legal and contractual review.
- Never modify the existing Laylaty live app or its backups without a separate controlled integration process.

## Reference architecture (target, not built yet)
1. **Frontend:** Next.js / React / TypeScript (Arabic RTL, accessible, responsive).
2. **API:** Node.js 26 LTS + TypeScript, stateless API, independent identity provider, narrow RBAC.
3. **Data:** PostgreSQL with tenant-scoped relationships and Row Level Security plus application authorization.
4. **Knowledge:** approved per-tenant sources, PostgreSQL search + pgvector; retrieve evidence before answering.
5. **Agent engine:** provider adapter for the OpenAI Responses API; structured tool calling, deterministic permission gates, citation/evidence policy, fallback to human.
6. **Channels:** merchant-owned website widget first; official WhatsApp Cloud API only after provider requirements and opt-in.
7. **Async:** Redis + job queue, transactional outbox/inbox, retry and deduplication for provider events.
8. **Observability:** traces with PII minimization, metrics, evaluation datasets and audit trails.
9. **Deployment:** isolated staging and production, encrypted secrets, managed database, managed backups, CI/CD and security checks.

Use current stable patches; do not pin unverified library versions. Distinctive models and providers are configuration, never hardcoded dependencies.

## First product milestone
- One tenant per merchant organization; link a Laylaty store only after server-verified approval and merchant consent.
- Import approved product/service descriptions, prices and stock status in **read-only** mode, with timestamps and source evidence.
- Customer widget: answer supported information only; refuse invented prices, inventory, refund promises, payment links, or bookings.
- Human handoff, merchant knowledge editor, audit history, and a small acceptance/evaluation suite.
- Pilot with fabricated data before any genuine merchants.

## Phase plan (delivery gates)
| Phase | What to build | Exit gate |
|---|---|---|
| 0 — Independence & contracts | Separate project root, connectors, tenant policy, tests, schema/API drafts | CI checks isolation, deny-by-default |
| 1 — SaaS core | Real auth, database, teams, customer conversations, merchant dashboard | Login/authorization, DB-scoped tests, backup restores |
| 2 — Evidence-based AI | Retrieval, model gateway, approved tools, human handoff | Measured accuracy, hallucination and safety evaluations |
| 3 — Laylaty pilot | Official merchant opt-in, verified server-to-server connector, event sync | No cross-store access, no mismatched source data |
| 4 — Messaging and operations | Website widget, WhatsApp Cloud API onboarding, billing/usage controls | Channel and operations QA; policy/legal review |
| 5 — External growth | Salla/Zid/Shopify/WooCommerce adapters, tenant provisioning | Each adapter passes independent security and functional tests |

## Source-status honesty
`nabeeh/src/core` is a **pure-domain demonstration**; it is not live SaaS, a login server, a provider API integration or a released AI employee. Existing `laylaty-ai/saas` experiments are legacy prototypes; keep them untouched until a documented migration. This new directory is **logically isolated within the existing private repository** as a transition step. **A separate private repository, hosting, database, CI secrets and billing account** are required before production to enforce full organizational/operational independence.

## Security invariants for phase 0
- No untrusted browser booleans can establish a connection or consent.
- A trusted server-side approval proof and authenticated tenant permission are required.
- Never return or use cross-tenant connection data.
- Revoked connections cannot be queried.
- No write/checkout/refund permissions in MVP.
- External Laylaty store IDs remain reserved after revocation; no silent tenant takeover.

Documented 2026-11-17; architecture and versions must be validated during implementation.

## Local two-store pilot

From `nabeeh/`, install dependencies with Node.js 26 and run `npm run pilot` with Docker available. Open the printed `127.0.0.1` URL. Choose a fixture store, grant consent, and link it. Reload to verify persistence, switch stores to see independent connection states, or revoke the link.

The pilot starts its own disposable PostgreSQL 17 container, applies the Nabeeh schema and runtime grants, and binds the UI and database to loopback. Each synthetic merchant receives a short-lived Nabeeh JWT and a separately signed synthetic installation proof. Press Ctrl+C to stop the pilot and remove its container. The offline handoff remains available separately. The external Laylaty issuer, product provider, WhatsApp and AI services require separate integration.

With Playwright and Chromium installed, run `python test/test_pilot.py <printed-loopback-url>` against a fresh pilot session.

The local pilot also exercises product answers. After linking a store, query `featured-01` for its current fixture snapshot or `stale-01` for the fallback when the snapshot is stale. The two companies intentionally share the same SKU and have distinct product data. The read-only API resolves product access from the authenticated tenant, the active connection and both catalog scopes. Replies follow existing evidence rules and never open a support ticket. The synthetic catalog seed runs only inside the local pilot's disposable database.

The pilot conversation accepts Arabic product names, asks for a more specific product when several names match, and writes unsupported or unverifiable questions to the selected store's follow-up inbox. Successful catalog replies show their source version. The conversation history belongs to the current authenticated actor, and the inbox requires a staff role. Each request ID is idempotent for its actor and connection. The pilot uses one conversation history per actor and store, and shows up to 50 recent turns or follow-ups. Name matching is designed for small pilot catalogs of up to 500 products.

The pilot's **مزامنة تحديث الكتالوج التجريبي** button retrieves revision 2 of the featured product from an in-process read-only fixture adapter. One store's refresh leaves the other store unchanged. The API checks management membership and both catalog scopes before retrieval, then rechecks the active connection before writing. Older or duplicate snapshots cannot overwrite a newer revision. The synchronization route is available only when a server-side product source is configured. The fixture adapter is not the live Laylaty API.

Staff can reply and close an open follow-up from the pilot inbox. The requester sees the same reply in conversation history. The pilot uses separate synthetic staff identities for inbox actions. A database constraint permits only one closure per follow-up, and an exact repeat by the same staff actor returns the original closure. Staff keep access to previously created follow-ups after catalog disconnection so they can finish those requests.

Open `/onboarding` from the local pilot to try the merchant application. External merchants must attach a document before submitting or resubmitting. A synthetic reviewer can request a replacement or approve the application. The fixture uses one generic document slot, PDF/PNG/JPEG and a 1 MiB limit. These are local test settings, not production document requirements. Use synthetic files only. Application state and attachments are stored in the disposable, tenant-scoped pilot database. The Laylaty selection is a fixture and does not establish a live integration. Run `python test/test_onboarding.py <printed-loopback-url>` against a fresh pilot to verify both paths.

During review of an external application, the matching fixture reviewer can download the attachment for the current pending revision. Replaced or finalized revisions are unavailable. The response forces a download and does not cache the attachment. Keep using synthetic files in this pilot.

After a fixture application is approved, **ابدأ إعداد نبيه** opens `/setup`. The merchant can save a store policy and up to 12 FAQs, then see the reply, evidence revision, or handoff reason. The simulator shares the conversation's catalog rules. Draft FAQs and policy are used by the simulator only. Price and stock questions in the simulator retain the catalog rules. Simulations create no customer messages or follow-up tickets. Run `python test/test_setup.py <printed-loopback-url>` against a fresh pilot.
