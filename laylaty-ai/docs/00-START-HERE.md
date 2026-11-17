# Laylaty AI — Secure Foundation

Status: **Architecture and inspection groundwork only. Not a deployed customer-service system.**

## Repository evidence (2026-11-17)
- Default branch `main` includes `README.md` (contents: `npx create-video@latest`) and a binary archive `lailty-platform-fixed.zip`.
- Archive contents have **not been verified**. No assumptions are made about its language, existing database, migrations, or authentication.
- This directory is deliberately isolated from the original files.

## Build boundaries
- Deploy Laylaty AI as a separate SaaS service. Integrate with Laylaty stores/halls via versioned APIs and signed events.
- Laravel modular monolith; choose Laravel/PHP/database versions **only after inspection**.
- Shared-nothing secrets and strict tenant-scoped data access; support dedicated tenancy later.
- Start with a message simulator; never send live WhatsApp or charge money in development.

## Safe next steps
1. Extract the ZIP in a temporary isolated working directory (not the existing website).
2. Inventory files, dependencies, entry points and migrations, without running application code.
3. Identify actual application framework/database and current security boundaries.
4. Determine whether reusing this repository is viable for Laylaty AI or whether a separate application repository is required.
5. Make an offsite recoverable backup before modifying application code.
6. Obtain explicit approval before running migrations against any existing database.

## Release gate
No production deploy until tenant-isolation tests, authz tests, webhook replay protection, privacy/retention review, secure backups and recovery drill are verified.

See `01-ARCHITECTURE.md`, `02-SECURITY-CONTROLS.md`, `03-ACCEPTANCE-TESTS.md`, and `scripts/inspect_archive.py`.
