# Codex instructions — Laylaty Next handoff branch

This branch is a **development handoff**, not the production codebase. Read `CODEX_HANDOFF.md`, then `laylaty-next-foundation-v1.0/AGENTS.md`, `laylaty-next-foundation-v1.0/README.md`, and `laylaty-next-foundation-v1.0/TESTING.md`.

## Scope
- Work on the source files in `laylaty-next-foundation-v1.0/`.
- This is a Laravel 13 + MySQL backend overlay and React + TypeScript + Vite frontend; `api-overlay/` is **not** a fully installed Laravel project.
- Create/install the Laravel application scaffold in a **separate working directory**, then integrate overlay files carefully. Do not assume the overlay alone starts.
- Audit auth, event membership, merchant isolation, SQL migrations, and all state transitions. Run actual tests before asserting completion.
- Follow brand palette #681B3B, #B58A4C, #FFFFFF, keep Arabic RTL and original logo geometry.
- Preserve backups, branch `main`, current Laylaty mobile app and hall software. No external deployment, production migrations, real payment calls, or secret modifications without explicit user approval.
- The archive in the repository root is an additional transfer backup. Use the **extracted source directory** as the canonical editable files.
