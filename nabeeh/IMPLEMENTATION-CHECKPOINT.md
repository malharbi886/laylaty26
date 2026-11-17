# NABEEH AI — Independent SaaS engineering checkpoint

Date: 2026-11-18. Working branch: `feature/laylaty-ai-secure-foundation` in `malharbi886/laylaty26`.

## Confirmed product decision

**نبيه | NABEEH AI** is a separate customer-service AI SaaS. Laylaty merchants will be the *first pilot* only. The pilot connector cannot make Nabeeh depend on Laylaty hosting, MySQL tables, merchant sessions, merchant subscriptions or credentials.

**Current limitation:** the Nabeeh source still resides under a separate `nabeeh/` directory inside the existing Laylaty private repository as a temporary transition. A new Nabeeh-only private repository and independently managed deployment, DB, secrets and CI must be provisioned before calling it operationally independent.

## Implemented and tested

- `src/core/connectors.ts`: tenant-owned external store IDs, scoped permission and revocation (in-memory domain prototype).
- `src/core/quick-connect.ts`: one-click merchant flow, idempotent operations, consent/entitlement guard contracts (in-memory domain prototype).
- `src/core/installation-proof.ts`: Ed25519 short-lived signed Laylaty statements with issuer, audience, nonce, store, independent tenant, actor, admin approval, merchant consent, **separate Nabeeh service activation**, and restricted read scopes.
- `src/api/jwt-identity.ts`: JWT signature/issuer/audience/freshness verification for NABEEH-owned identity provider, with remote JWKS pinned to issuer HTTPS origin. **Actual login/registration identity provider is not built.**
- `database/0001_independent_core.sql`: NABEEH-only PostgreSQL DDL with forced Row Level Security, tenant policies, membership, unique external store ownership, product knowledge, nonce and audit tables.
- `src/storage/postgres-tenant.ts`: transactional tenant context with rollback and pool release.
- `src/storage/postgres-nonces.ts`: atomically consumed single-use digest records in PostgreSQL.
- `src/storage/postgres-connections.ts`: persistent verified store linking with membership checks, revocation, and audit events.
- `src/api/persistent-server.ts`: independently authenticated, PostgreSQL-backed API factory for store status, signed installation, and disconnect. **No public listener or deployment configuration included.**
- `src/core/product-knowledge.ts`: deterministic evidence-only reply prototype with price/stock freshness and handoff for missing sources. **No connected LLM.**
- `demo/laylaty-one-click.html`: branded illustrative Arabic RTL page, not wired to live accounts.
- `test/` and GitHub Actions: Node 26 tests including **real PostgreSQL 17 on an ephemeral CI database**, RLS, signed installer, database uniqueness, audit records, role permissions, and signed JWT HTTP API.
- No real Laylaty merchant data, payment, or customer communications were accessed or changed.

## Actual API contract (internal, non-deployed)

| Method | Path | Action |
| --- | --- | --- |
| GET | `/healthz` | Basic non-sensitive health |
| GET | `/v1/laylaty/connections/{storeId}` | Merchant-scoped connection state |
| POST | `/v1/laylaty/connections` | Signed merchant-authorized installation |
| DELETE | `/v1/laylaty/connections/{storeId}` | Revocation |

The POST payload contains `externalStoreId` and a verified, short-lived `installationProof` issued **by Laylaty's authenticated backend**, not by the customer browser or the Nabeeh frontend.

Independent NABEEH bearer access is mandatory for all non-health routes. User membership is rechecked against NABEEH's own PostgreSQL table; the JWT role is not trusted to grant owner privileges.

## Architecture and privacy rules

1. Never put Nabeeh tables in Laylaty MySQL. Never use a shared cookie or direct Laylaty DB connection.
2. Separate, authenticated server-to-server Laylaty connector only, with revocable read-only scopes.
3. Tenant ID and actor are from verified independent credentials, not JSON or URL parameters.
4. Laylaty signed proof must state verified ownership, administrative approval, **service activation**, explicit merchant consent and exact allowed scopes.
5. Latest product prices/inventory only; no unverified customer payment, refund, final booking or pricing action.
6. Handle customer personal data and any international processing according to applicable Saudi data protection rules after legal/privacy review.
7. No production migrations, public web server deployment or live data sync without inspecting the true Laylaty API and approved hosting/security plan.

## To run tests locally (technical)

Requires Node.js 26:

```sh
cd nabeeh
npm install
npm test
```

The default suite skips the PostgreSQL integration unless `NABEEH_TEST_POSTGRES=1` and a disposable, localhost-only `nabeeh_ci` PostgreSQL database is available; the GitHub Actions workflow creates that disposable PostgreSQL 17 service automatically. The integration test refuses any other DB host/name.

No separate npm lockfile is committed yet; create and commit one when preparing the standalone repository before deploying.

## Next milestones (NOT completed)

1. Create the Nabeeh-only private repository, dedicated hosting and database; verify TLS and isolated backups.
2. Implement actual NABEEH registration/login/organizations, provider configuration, account recovery, MFA, managed JWT key rotation and secrets.
3. Integrate true independent JWT authenticator into deployed API bootstrap, rate limiting, CSP, CSRF/OIDC web gateway, and reliable database migration workflow.
4. Build actual Laylaty **trusted issuer** endpoint, merchant-admin enablement and consent form after inspecting the real Laylaty application; this test helper is not an issuer implementation.
5. Develop merchant dashboard and live one-click button with status/sync progress without showing API keys to merchants.
6. Build real per-merchant knowledge ingestion/retrieval, evaluation and model adapter; add human handoff, web chat and later WhatsApp Cloud API.
7. Production-grade nonce cleanup, auditing, monitoring, backup/restore tests, multi-worker correctness, PDPL review, penetration testing.
8. Add subscriptions and usage limits controlled by Nabeeh, separate from Laylaty.

**Status language:** A tested engineering foundation with real disposable-DB integration tests. **Not** a live or deployable SaaS service, and **not** a connected Laylaty production integration.
