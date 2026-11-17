# Security baseline — mandatory implementation controls

## Threat model
Assets: customers' personal data; private business knowledge; WhatsApp/API tokens;
booking/order information; prompts and tool execution privileges.
Threats: IDOR/BOLA, cross-tenant leakage, credential exposure, webhook spoofing and replay,
prompt injection, malicious uploads, SSRF, queue retry duplicates, stale authorization,
privilege escalation and accidental over-collection.

## Controls
1. **Tenant isolation:** Resolve tenant from a verified membership or signed integration
   mapping. Scope every read/write/export/search and queue job. Use authorization policies.
   Never trust a tenant_id from a request body as proof of ownership.
2. **Authentication:** short-lived sessions/tokens, MFA for privileged accounts,
   least-privilege service clients, revocation, separate platform admin and tenant roles.
3. **Sensitive data:** TLS, encryption at rest and for selected sensitive fields, secure
   secret storage, key rotation, private file storage with expiring authorized downloads.
   Keep secrets out of git, responses, logs, telemetry and AI prompts.
4. **Webhooks:** verify the provider signature on the exact raw body; constant-time
   comparison, payload limits, source-to-tenant mapping, dedupe by provider event ID,
   and bounded retries. Never execute tools within webhook HTTP request.
5. **AI safety:** uploaded docs/messages are untrusted data, never system instructions.
   Tools use strict typed schemas, server-side policy evaluation and action approval.
   Never claim confirmed payment, booking, inventory or price without authoritative result.
6. **Queue and concurrency:** tenant context is explicitly carried and reauthorized.
   Use idempotency for externally visible actions and transactional state transitions.
   Cancel queued AI replies once a human takes ownership.
7. **Privacy:** explicit purposes, consent and channel policies, minimal data collection,
   configurable retention, user access/deletion workflows, documented processors.
   Evaluate Saudi PDPL obligations and international data transfer before live launch.
8. **Operations:** encrypted point-in-time backups where supported, restore tests,
   isolated staging without real customer data, dependency audit, centralized alerts,
   incident response playbook and short retention of security logs.
9. **Uploads and web imports:** content type validation, size caps, malware scanning
   where available, safe parsers, SSRF controls, domain allowlists and timeouts.
10. **CI:** no credentials in source; dependency and secret scanning; static analysis;
    unit, integration, authorization and tenant isolation tests before merge.

## Stop conditions
Never run migrations on an existing database or change APP_KEY without explicit approval.
Never enable production WhatsApp sends, charges or customer data imports during foundation.
