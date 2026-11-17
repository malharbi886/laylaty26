# Target architecture — independent SaaS with Laylaty integration

## Trust boundaries

```text
WhatsApp / Web Chat / Simulator
         |
Channel Adapter (signature verification, size limit, dedupe)
         |
Authenticated Tenant Context (server-derived)
         |
Conversation Service / AI Orchestrator / Human Handoff
         |              |
Policy-based Actions     Approved Knowledge (tenant-filtered)
         |
Integration Gateway (scoped service credentials; idempotency)
         |
Laylaty APIs (authoritative orders, bookings, catalog)
```

## Modules
Identity, Tenancy, Agent Configuration, Knowledge, Conversations, Channels, Leads,
Automation, Handoff, Billing/Usage, Integrations, Security/Audit.

## Data ownership
- Laylaty owns order, booking, price, availability and payment truth.
- Laylaty AI owns conversation state, agent settings, approved KB, leads and usage records.
- External merchants own their information; their integrations must use tenant-specific permissions.
- No shared live cross-tenant embeddings or conversational memory.

## Data model design (not applied migrations)
`tenants`, `users`, `tenant_memberships`, `roles`, `agents`, `agent_versions`,
`knowledge_sources`, `knowledge_documents`, `knowledge_chunks`, `customers`,
`customer_identities`, `conversations`, `messages`, `conversation_events`,
`handoff_assignments`, `leads`, `channel_connections`, `webhook_events`,
`workflows`, `workflow_runs`, `action_requests`, `usage_events`, `audit_logs`.

All tenant-owned records must be tenant-scoped, including background jobs and vector search.
Cross-tenant relationships require composite constraints or explicit guards. Tenant ID must not
come from an unauthenticated client-supplied input.

## Scaling strategy
- Start with a modular monolith and queue workers managed separately from HTTP processes.
- Use an outbox for business events; consumers dedupe using source, event ID and tenant.
- Use versioned event payloads, bounded retries, DLQ and alerts.
- PostgreSQL or MySQL for production only after verifying existing application and operations.
- Treat availability and prices as live API reads, not persistent AI-generated facts.

## Human control
A conversation in HUMAN_HANDLING cannot send any AI reply. The worker must atomically
recheck the current state immediately before enqueueing a response for delivery. Every
business tool requires allowlist, tenant authz and approval where relevant.
