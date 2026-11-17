# Standalone SaaS persistent demo (NOT production)

- `src/DemoPersistentInbox.php` uses a file and exclusive `flock` for local testing.
- `tests/demo_persistence_test.php` verifies 20 conditions using a temporary data file (removed when tests finish). Existing retained synthetic GitHub fixtures are not modified or deleted.
- `database/mysql_schema_proposal.sql` is a draft of a NEW MySQL 8+ database schema, **not executed**.

## Limitations
The demo has NO login/authentication, membership validation or subscription enforcement inside this component. Caller-provided tenant IDs are NOT secure identities. It is not safe for multiple servers, concurrent external delivery, sensitive user data or live production. The caller must verify tenant membership and quote provenance; the persisted text parameter is not independently content-checked. The file store offers only local demo persistence and version checks, not a durable SQL-backed message queue.

## Local test
`php laylaty-ai/saas/tests/demo_persistence_test.php`

For a real SaaS: wire authenticated tenant identities to all SQL queries, test the database constraints on a disposable database, add locked status transitions and transactional outbox, implement audited roles and secure subscriptions, and test backup/restore and privacy controls.
