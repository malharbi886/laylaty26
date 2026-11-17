# NABEEH AI — painless first pilot connection to Laylaty

**Accepted product decision:** NABEEH is a **separate SaaS product**, and Laylaty merchants are only the **first pilot audience**. No sharing of the Laylaty SQL database, passwords or infrastructure.

## Merchant experience (minimal steps)
1. Merchant selects **نبيه** among the five Laylaty registration service checkboxes.
2. Laylaty admin reviews and approves the merchant, then separately activates the chosen NABEEH service.
3. From the merchant dashboard, the merchant clicks **ربط نبيه** and explicitly consents to **read-only** approved data.
4. Laylaty securely confirms store ownership, approval, service status and consent to NABEEH through server-to-server authentication.
5. NABEEH creates a separate tenant/store binding, shows **متصل**, and starts an approved-data sync.
6. Merchant may disconnect at any time. A revoked connection cannot be silently transferred or resumed by another tenant.

**No merchant-entered API keys.** Idempotent requests must prevent duplicate installations. Store and tenant identifiers are **different namespaces**; clients cannot assert their own approval or change tenant.

## Backend interaction contract (design, not live)
- Laylaty UI -> Laylaty authenticated backend: "Start NABEEH authorization for store X". Store X must be owned by the currently authenticated merchant.
- Laylaty backend -> NABEEH integration callback: signed, short-lived, single-use installation assertion with issuer, audience, nonce, expiry, merchant/store identifiers, and requested **read-only scopes**.
- NABEEH backend -> Laylaty backend: check assertion, confirm actual store owner, administrative approval and merchant consent. Never trust only an HTTP boolean or guessed Store ID.
- NABEEH backend -> its own data store: transactionally reserve unique `(provider, externalStore_id)` and independent tenant ID, attach scopes, write audit events.
- Laylaty -> NABEEH: signed, replay-protected updates for approved products/services/prices and stock or equivalent secured API sync. Scope and source version must be validated.
- NABEEH -> merchant UI: neutral connection state (ready, pending, connected, revoked); no secrets or credentials.
- Revocation: immediately deny reads and background jobs, invalidate credentials and request re-authorization for reconnect.
- Failed verification: fail closed and show actionable merchant-friendly explanation without leaking authentication details.

### Security requirements before real integration
- Signed callbacks, short-lived state/nonce + replay tracking, no token material in browser/local storage, request rate limiting, secret rotation and audit.
- Durable transactional uniqueness; in-memory maps in the prototype are insufficient across servers.
- Session-derived identity, real admin RBAC, encrypted credentials, service entitlement verification from trusted billing state.
- Scoped retrieval (including vector search), jobs and file metadata, never trusting a tenant ID or instructions embedded in product content.
- Data freshness checks before quoting prices; escalate stale/uncertain facts to a person.
- Customer order lookups require separate verified-customer identity and a separately granted order status scope. No checkout/refund or silent changes.
- Confirm applicable privacy/security and data-location obligations before onboarding real merchants.

## What has been implemented in code
- `src/core/connectors.ts`: permission-enforced, tenant-scoped connection registry prototype.
- `src/core/quick-connect.ts`: one-click orchestration; validates entitlement, approved installation and consent through separate trusted authority contracts, idempotent double-click and safe disconnection.
- `src/core/product-knowledge.ts`: evidence-only product reply demo. Rejects mismatched store/SKU, stale/invalid price and stock, and provider failures. Uses human handoff instead of inventing an answer.
- `demo/laylaty-one-click.html`: luxury Arabic RTL **illustrative UI** using Laylaty pilot identity colors.
- `test/*.test.mjs`: Node-native tests verifying core isolation, one-click flow and product accuracy checks.

**The HTML preview is not wired to the TypeScript domain prototype.** No API server, live Laylaty callback, PostgreSQL, OAuth, WhatsApp, OpenAI API, or deployed hosted SaaS has been implemented. Tests use fabricated merchants and product information, no private/live credentials. Existing Laylaty code and old fictional conversations remain untouched.

## Next implementation gate
Build a separate NABEEH staging API, verified sessions, durable tenant/connection tables, signed installation callback and outbox, and connect the one-click UI to that API. Only after authentic Laylaty API sources are inspected may the external Laylaty pilot connector be deployed.

For a full developer walkthrough see `README.md`.
