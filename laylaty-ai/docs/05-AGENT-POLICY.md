# Versioned agent configuration and allowed tools

These isolated PHP classes are foundation components only, not yet integrated into Laravel.

- `AgentConfiguration` validates an immutable snapshot of tenant ID, agent ID, version, name, language, publishing state and allowed tool identifiers.
- `AgentExecutionPolicy` denies execution for a different tenant, unpublished agent, or unlisted tool.
- Only selected read-only tools are allowed automatically.
- `booking.request`, `order.create`, and `complaint.escalate` require human approval.
- `assertToolCallAllowed()` also validates model-proposed arguments (treated as untrusted / prompt-injectable): tenant-like keys (`tenant_id`, `merchant_id`, ...) must equal the authenticated tenant, privilege keys (`approved`, `role`, ...) are rejected, and depth, count and size are bounded.

## Crucial production boundaries
The boolean `hasApproval` is **not** an authentication mechanism. Production code MUST derive approvals from an authenticated, tenant-owned, unexpired, single-use approval record scoped to the exact action and payload hash. Never accept approval from a client boolean or LLM output.

An approved tool must independently check the target record's ownership and the caller's authorization, and execute idempotently via authenticated APIs. A booking request is not a confirmed booking.

Use durable published versions; changes must create a new version. Audit publishes, revocations and actions. Do not send customer data to external AI providers before applying the privacy and consent rules.

Run: `php laylaty-ai/foundation/tests/agent_policy_test.php`.

No existing database or production API has been modified.
