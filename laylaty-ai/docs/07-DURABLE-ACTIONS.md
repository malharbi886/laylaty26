# Durable action execution contract (design; no existing database changes)

These foundation classes only validate an action before persistence. They do **not**
provide exactly-once external execution.

## Action execution sequence
1. Authenticate the staff/service principal and resolve tenant membership server-side.
2. Validate conversation state, scoped approval record, target resource ownership,
   effective permissions and canonical action payload.
3. In one database transaction, atomically mark the approval consumed (CAS/conditional
   update) AND insert the operation plus outbox entry with unique tenant-qualified
   idempotency key.
4. Commit. Separate queue worker claims an outbox entry with locking and lease expiry.
5. Immediately recheck authorization and conversation ownership before delivery.
6. Call remote Laylaty API with tenant-scoped short-lived credentials and the
   same stable idempotency key.
7. Save authoritative response. Retry only retryable failures with exponential
   backoff and a dead-letter state. Never silently send a second booking on timeout.
8. Emit audit and usage events with redacted content; alert on stuck work.

## Proposed operation lifecycle
`PENDING -> CLAIMED -> SUCCEEDED`
`CLAIMED -> RETRYABLE -> CLAIMED`
`CLAIMED -> FAILED_PERMANENT`

## Required database uniqueness (future migration only)
- unique (`tenant_id`, `idempotency_key`) in operations;
- unique (`tenant_id`, `approval_id`) for approval consumption;
- unique (`tenant_id`, `operation_id`) in outbox;
- explicit tenant scope in each relation and background-job payload.

**CAUTION:** A durable outbox plus idempotent remote endpoint is required to
survive crashes/retries. The PHP objects in this folder do not fulfill those
requirements until integrated with transactions and worker controls.

## Laylaty API boundary
Laylaty remains system of record for prices, bookings and orders. Agent
requests may create only authorized drafts/requests. A booking is confirmed
solely by the Laylaty API's confirmed status, never by the model.
