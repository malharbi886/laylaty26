# Approved rollout: Laylaty stores first, then external SaaS

**Decision 2026-11-17**: Launch the independent customer-service AI SaaS **first for merchants operating inside Laylaty**. After validating onboarding, product sync, tenant isolation and support processes with Laylaty merchants, expand to outside e-commerce platforms and general companies.

This changes rollout priority, **not product ownership**: the AI SaaS remains a separate central system. Laylaty is its first supported integration, not its required database/backend or its permanent only customer segment.

## Phase 1 — Laylaty (priority)
1. A Laylaty merchant opts in to the AI SaaS and authorizes a merchant-scoped integration.
2. Resolve exact merchant/store ownership using Laylaty's trusted server-to-server identity and the SaaS tenant mapping. Never trust store_id from a browser or webhook body.
3. Create one company/tenant and store-connection mapping; provision its employees and access separately.
4. Sync products/services, prices, stock and order status **read-only** through signed authenticated APIs or events with version checks, idempotency and auditing.
5. Configure approved company knowledge, brand tone, and escalation policy.
6. Offer a website chat widget and, after separate integration approval, WhatsApp Cloud API.
7. Customer purchases/payments remain directly with the merchant. Never collect merchant customer payment via SaaS or confirm an order without a trusted verified source.
8. Measure support quality, wrong-price prevention, escalation, and isolation before broad rollout.

### For stores offering appointment-based services
Adapt product data to services, booking slots, available dates and locations; do not invent service availability. Store and hall workflows may differ; read their trusted systems independently. Halls do not need POS.

## Phase 2 — External marketplaces
Add adapter packages for Salla, Zid, Shopify, WooCommerce and custom APIs. Each adapter has its own OAuth/credential rules, webhook signature verification, field mapping, pagination and deauthorization lifecycle. No other adapter is marked active until tested with the official platform.

## Strict boundaries
- No change to existing Laylaty app, merchant database, live hosting, or original site for this phase.
- Keep prior synthetic accounts/fixtures/chats intact; never delete without explicit user request.
- New demo adapter code accepts **only simulated data**; it is NOT a live Laylaty integration.
- Before live integration inspect the current Laylaty project sources, identify its authentic API/data contracts, and approve a secure deployment/credential path.
- Do not expose generic demo secrets or untrusted tenant identity to the client.
