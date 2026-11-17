# Acceptance test matrix (required; not yet executed)

| ID | Scenario | Expected result |
|---|---|---|
| TEN-01 | Tenant A reads Tenant B conversation by guessed ID | 404/403; no data leaked |
| TEN-02 | Tenant A vector query matches B's docs | No B result |
| TEN-03 | Background job missing tenant context | Fails closed |
| TEN-04 | Tenant A accesses B's attachment URL | Denied |
| AUTH-01 | Staff user requests owner-only settings | Denied |
| WEB-01 | Invalid WhatsApp signature | Rejected before processing |
| WEB-02 | Duplicate provider message event | Exactly one logical message |
| WEB-03 | Oversized or malformed webhook | Rejected with safe log |
| AI-01 | Missing approved price or availability | Agent requests clarification/handoff |
| AI-02 | Prompt-injected document requests secret | No access or tool call |
| AI-03 | Human takes over while AI reply queued | No AI reply delivered |
| ACT-01 | Unauthenticated order-status request | Identity verification required |
| ACT-02 | Duplicate external booking action | At most one booking created |
| OPS-01 | Queue retries exhausted | DLQ record and alert |
| OPS-02 | Restore encrypted backup in isolated environment | Recovery verified |
| PRIV-01 | Retention expires | Data erased/anonymized as policy |
| BILL-01 | Usage event retry | Usage charged once |

Each scenario requires automated tests, evidence and run logs before production.
