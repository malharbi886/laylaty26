# Store Connection — Generic Signed Webhook Prototype

## What is implemented
`DemoStoreConnector` provides a standalone, **in-memory** demonstration of:
- per-organization and per-connection isolation;
- membership authorization for connection setup, revocation and catalog access;
- exact-body HMAC SHA-256 signature with a signed timestamp (300-second maximum skew);
- idempotency by connection ID + event ID;
- product upsert version checks so older price/stock data does not overwrite newer data;
- approved product fields: SKU, name, price in **minor SAR units** (e.g. 10500 = SAR 105), stock, source and version;
- no platform checkout, orders, refunds or financial transactions.

## Test locally
```sh
php laylaty-ai/saas/tests/demo_store_connector_test.php
```

## Generic webhook example (synthetic)
The webhook body must contain `event_id`, `type: "product.upsert"`, and:
```json
{"event_id":"demo-event-001","type":"product.upsert","product":{"id":"sku1","name":"Demo product","price_minor":10500,"currency":"SAR","stock":3,"version":1}}
```
Signature: lowercase hexadecimal HMAC-SHA256 of `<unix_timestamp>.<raw_request_body>`
using the connection secret; send the timestamp and signature as two separate values
to a trusted API controller **when that controller is built**.

## Security and completeness limits
**Not a live e-commerce integration.** No HTTP endpoints, OAuth/installation flow,
Salla/Zid/Shopify/WooCommerce platform credentials, real webhook listeners,
provider webhook canonicalization, durable event store or production catalogue DB exist yet.
The provider names other than `generic` deliberately fail closed.
Webhook delivery in this demo is accepted only with a configured shared secret.
This pattern is **our private generic protocol**, not a claim that any merchant platform
uses this HMAC format.

In production, each provider adapter must implement its official app registration,
token lifecycle and signature format. Use a verified server session instead of a
caller-supplied `userId` in setup and query methods. Store secrets encrypted in a
secure server-side store; never print them, ship them to the browser, or commit them.
Persist replay IDs and product versions transactionally; rate limit and protect
event size and concurrency. Scope merchant quotes and knowledge retrieval to verified
tenant and connection. Establish provider-specific rules for deleted products,
out-of-stock policies, tax, currency and actual sellability before giving customers
definitive offers. Never assume an accepted webhook means a purchase was placed.

All past fixtures and accounts are unchanged. No migrations, external network calls
or production credentials were used.
