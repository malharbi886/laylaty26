# Durable webhook replay prevention — design, not a migration

The `PdoReplayStore` adapter requires this table to exist in a **separate approved
test database** before use. No migrations have been executed on the existing app.

For MySQL / PostgreSQL (adapt column syntax for your selected engine):

```sql
CREATE TABLE webhook_replay_keys (
    event_key CHAR(64) PRIMARY KEY,
    status VARCHAR(16) NOT NULL DEFAULT 'processing'
        CHECK (status IN ('processing', 'processed', 'failed')),
    lease_expires_at BIGINT NULL,          -- unix seconds; set while 'processing'
    attempts INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at BIGINT NULL                 -- unix seconds
);
CREATE INDEX webhook_replay_keys_status_lease ON webhook_replay_keys (status, lease_expires_at);
```

If an earlier draft of this table (event_key, created_at only) was created in a
test database, add the new columns instead of recreating it (existing rows are
treated as already processed, preserving their duplicate protection):

```sql
ALTER TABLE webhook_replay_keys ADD COLUMN status VARCHAR(16) NOT NULL DEFAULT 'processed';
ALTER TABLE webhook_replay_keys ALTER COLUMN status SET DEFAULT 'processing'; -- PostgreSQL syntax
ALTER TABLE webhook_replay_keys ADD COLUMN lease_expires_at BIGINT NULL;
ALTER TABLE webhook_replay_keys ADD COLUMN attempts INT NOT NULL DEFAULT 1;
ALTER TABLE webhook_replay_keys ADD COLUMN updated_at BIGINT NULL;
```

## Status lifecycle

`reserve()` inserts the key as `processing` with a lease (default 300 s). The
consumer calls `markProcessed()` after the event is durably handled, or
`release()` / `markFailed()` on failure so the provider retry is accepted.
A `processing` row whose lease expired (crashed worker) is re-claimed atomically
by the next `reserve()`. `processed` keys always reject duplicates.

## Production delivery invariant

**Do not** reserve a key, commit it, then merely enqueue a volatile task. A worker
or queue failure between those steps could permanently lose a valid event.

Correct implementation uses a **single DB transaction** to:
1. Validate raw body signature and determine the connected tenant server-side.
2. Insert a unique event key.
3. Persist the normalized inbound event and outbox record (same transaction).
4. Commit, then dispatch asynchronously from the durable outbox.
5. Respond 200 promptly. Retries are identified by the unique key.
6. Process from the outbox with idempotent side effects, bounded retries and DLQ.
7. Retain replay keys longer than the maximum provider retry period.

Use the provider's logical **message/status event identifiers**, not one key for
an entire webhook envelope, which may contain multiple events. Include trusted
connection/tenant identity in the dedupe namespace.

Never treat all SQLSTATE 23000 constraint failures as a successful duplicate;
the adapter distinguishes MySQL error 1062 and SQLite constraint 19, and
PostgreSQL SQLSTATE 23505.

## Safety

No production webhook endpoint exists in this foundation. Meta integration also
needs payload validation, rate limits, mapping `phone_number_id` to an authorized
tenant, and customer consent/channel-window checks.
