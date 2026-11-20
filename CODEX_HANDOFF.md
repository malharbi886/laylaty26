# Laylaty Next Foundation v1.0 — Codex handoff

The source code and instructions have been **imported into this private GitHub branch**.

## Start here
1. Open repository `malharbi886/laylaty26` and select branch `codex/laylaty-next-foundation-v1`.
2. Work directly in folder `laylaty-next-foundation-v1.0/`. **Do not edit `main`**.
3. Read `AGENTS.md` (branch root), `laylaty-next-foundation-v1.0/AGENTS.md`, `README.md`, `ARCHITECTURE.md`, and `TESTING.md` in that folder.
4. First review security and verify the code; then complete the missing Laravel skeleton on a separate working copy, install dependencies, run lint, tests, and build React. Do not declare it production ready without passing tests.
5. Keep production Bluehost, existing Laylaty app and hall management program untouched. Never run migrations on production without approval. No live payment processing or real SMS/WhatsApp notifications.
6. Do not expose credentials, commercial records or customer data.

## Project layout
- `laylaty-next-foundation-v1.0/api-overlay/`: Laravel API overlay, migrations, controllers, models, tests.
- `laylaty-next-foundation-v1.0/frontend/`: React + TypeScript + Vite.
- `laylaty-next-foundation-v1.0/scripts/`: local setup guidance.
- `laylaty-next-foundation-v1.0/backend.env.example`: example only, not real secrets.
- `laylaty-next-for-codex-transfer.tar.xz`: backup archive of the imported project (49 files), not the source-of-truth edit location.

## Acceptance targets
Verify tenant isolation, event invite permissions, member-only budget restrictions, store document access, event task ordering integrity, and business logic. Report passing and failing test names and any environment limitations.
