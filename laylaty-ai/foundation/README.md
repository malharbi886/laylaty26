# Security foundation — current implementation

This folder is **not a deployable SaaS application** and is not yet integrated with the archive at repository root.

## Verified locally (PHP 8.4 CLI)
- `php tests/security_test.php` — basic guard and webhook signature tests.
- `php tests/extended_security_test.php` — ten test cases for tenant membership checks and webhook replay gate.
- `php -l` — syntax linting of local foundation source/test files.

## Production requirements before integration
- The tenant context MUST come from authenticated server-side membership, never directly from a request parameter.
- `ReplayStore` MUST have a persistent, **atomic** unique-key implementation (e.g. unique index + transactional insert). The in-memory test adapter is NOT production-safe.
- Meta webhook signature validation must operate on the exact raw request body, and the HTTP entry point must add size limits, trusted channel-to-tenant mapping, error handling, and durable enqueue after a committed reservation.
- Webhook payloads can contain multiple message/status events; each must be identified and deduplicated at the correct logical event granularity.
- Tenant authorization is defense in depth and does NOT replace scoped database access, policies, integration authorization or tests.
- Never process messages containing customer data until retention, consent, audit, encryption and access policies are implemented.

## Testing
```sh
php laylaty-ai/foundation/tests/security_test.php
php laylaty-ai/foundation/tests/extended_security_test.php
```

No migrations or production connectors have been executed. The archive `lailty-platform-fixed.zip` still requires inspection before deciding the correct Laravel integration point.
