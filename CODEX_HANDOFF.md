# Laylaty Next — Codex handoff

This branch is an **isolated development handoff**; do not merge into `main` or deploy without the owner's approval.

The project is a Laravel 13 + MySQL + React/TypeScript prototype, including customer membership, event plans, shared event tasks, merchant onboarding and tenant isolation. This is **not production ready**.

## Initial instructions for Codex

1. Read `AGENTS.md` and `CODEX_START_HERE.md` in the source bundle.
2. Extract `laylaty-next-for-codex-transfer.tar.xz` in your workspace with `tar -xJf laylaty-next-for-codex-transfer.tar.xz`.
3. Work inside `laylaty-next-for-codex`. The `api-overlay/` directory is an overlay, **not a complete Laravel application**; read the README before running installation commands.
4. First perform a code-security and architecture review. Then create a complete Laravel skeleton on an isolated working copy, integrate overlay code, install dependencies, run tests, and report exact results.
5. Never run database migrations against production or change existing Laylaty app, hall management, payment or Bluehost systems without explicit approval.
6. Do not include secrets, credentials, customer records, or test data in Git. Keep the original brand logo unchanged if assets are supplied.

**Branch:** `codex/laylaty-next-foundation-v1`

The archive is reconstructed from the previously prepared Laylaty Next 1.0 project (49 source/documentation files). Source is not yet fully validated for production.
