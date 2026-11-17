# Synthetic Test Accounts — Persistent Test Dataset

**Keep these test fixtures until the repository owner explicitly requests deletion.**

This folder contains `test_accounts.json`: three fictional businesses, five fictional user
profiles, three fictional customers and three fictional conversations. The labels and IDs
are test-only and contain no phone numbers, emails, passwords, tokens, payment information
or actual customer records.

## Status
- These are **fixture identities**, NOT real accounts created in a deployed application.
- Data is stored in GitHub source control, separately from `main`.
- No database migration, signup, customer import, email or WhatsApp send was performed.
- For future Laravel integration, create test accounts in a wholly isolated test database
  after inspection and approval. Never seed this into an existing production database.

## Test
```sh
php laylaty-ai/foundation/tests/test_synthetic_accounts.php
```
Expected: `TOTAL 24 TESTS PASSED` on the initial fixture set.

The checks validate static fixture referential consistency and simulated authorization.
They do **not** prove that a production database, API, queue or RAG engine enforces
tenant isolation. End-to-end tests against real code paths will still be required.

## Retention
Do not delete or replace fixture accounts, test identities, or their records by default.
Any later test setup should be repeatable and non-destructive. Production privacy retention
policy for real people is separate and cannot be overridden by this fixture policy.
