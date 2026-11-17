# NABEEH AI — Codex review handoff

NABEEH AI | نبيه is an independent customer-service AI SaaS. Laylaty merchants are its first **optional pilot integration**, not a backend, identity or database dependency.

## Read
- `index.html`: interactive Arabic RTL browser demo with **fictional** merchants, catalog and simulated chat.
- `README.md`: demo limitations.
- `REVIEW_FOR_CLAUDE_CODE_AND_CODEX.md`: detailed review request.
- `nabeeh/src/`, `nabeeh/database/`, `nabeeh/test/`: distinct SaaS security and database prototype in the same working branch.

## Codex instruction
Review all four referenced paths. Run tests. Audit access control, independent JWT identity, Laylaty-signed installation proof, nonce replay, PostgreSQL RLS, tenant separation, permissions, XSS/CSRF, HTML accessibility and mobile RTL layout. Deliver file/line-specific severity-ranked findings, proof of tested results, and a plan for a working independent production product. **Do not change production, create live connections, process personal information, or run migrations outside an isolated ephemeral test database.**

Do not modify Laylaty's live website, MySQL, backup or `main`. Never claim the offline demo is live AI, WhatsApp or production-integrated. If fixes are requested, prepare a separate feature branch and draft PR.

Suggested opening prompt:

"Review nabeeh/codex-handoff-v1 and nabeeh/src, nabeeh/database, nabeeh/test. Prioritize security, SaaS independence, isolation, working tests and Arabic UI. Report findings first and leave production unchanged."
