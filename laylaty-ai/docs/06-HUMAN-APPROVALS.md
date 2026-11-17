# Human approvals — guard implementation

`ActionApproval` and `ActionApprovalPolicy` enforce tenant/action/payload/expiry
matching and reject consumed, revoked, pending, expired and self-approved requests.

IMPORTANT: The policy is **pure validation**, not an approval service, and the
records must be retrieved from trusted persistence. Never accept the approval
record, approver identity or approved status from the AI model, client input,
or an unsigned integration payload.

## Production implementation requirements
1. Approver must be independently authenticated with tenant-scoped role/permission.
2. Store the exact canonical action payload hash; define canonical JSON serialization.
3. Tie approval to immutable specific action ID, requester, tenant and expiry.
4. Consume each approval exactly once via conditional update/unique action claim
   within the same transaction that records an outbox entry.
5. Use an idempotency key to prevent double execution after worker retries.
6. Re-evaluate current source-of-truth authorization, business policy and resource
   ownership before executing any external order/booking action.
7. Log approve/deny/revoke/use audit events without sensitive payloads.
8. Never permit model output to set `hasApproval=true` as authorization.

Run `php laylaty-ai/foundation/tests/action_approval_test.php`.
This foundation is not connected to the live application or database.
