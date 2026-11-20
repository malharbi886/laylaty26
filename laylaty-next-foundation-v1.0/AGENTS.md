# Codex instructions — Laylaty Next | ليلتي

## Objective
Continue implementation of the Laylaty multi-merchant weddings/events platform from this starter source, prioritizing correctness, security, and reuse.

## Project structure
- `api-overlay/`: Laravel **overlay only**; it is NOT an independently bootable Laravel repository. Bootstrap a clean Laravel 13 project in a NEW `runtime/backend` directory, then install the overlay there.
- `frontend/`: React + TypeScript + Vite, Arabic RTL.
- `README.md`, `ARCHITECTURE.md`, `TESTING.md`: source of project requirements and known limitations.

## Hard safety limits
1. Work only in a development copy. Never edit an existing production site, backup, or legacy Laylaty app.
2. Never run migrations, seeders, destructive commands, or change a real database without explicit approval and verified test DB connection.
3. Never introduce real payments, custody of customer funds, or production API keys. User pays merchant directly. Wallet is informational only, not stored value.
4. Tenant access must be authorized server-side. All store resources are scoped to the authorized store and branch; enforce role-based privileges and audit important mutations.
5. Halls have a dedicated booking/commission workflow, and DO NOT use the store POS. Other merchants use subscriptions, not booking commissions.
6. Do not recreate or alter the original Laylaty logo. Use existing official assets only; until supplied, keep textual logo clearly a placeholder.
7. Brand: #681B3B, #B58A4C, #FFFFFF. Arabic RTL first, accessible responsive UI.
8. Keep event budget private from invited participants by default; never leak cross-event, cross-merchant, or confidential business-document data.
9. No automatic deployment, external repository push, or secrets transmission without user permission.

## First task for Codex
1. Audit and explain current files, including framework completeness, security, schema constraints, and testability.
2. Establish a bootable clean Laravel 13 backend locally using `api-overlay` as a layer, preserving overlay source.
3. Install dependencies in isolated runtime only if available. Check PHP/Composer/Node/MySQL versions.
4. Run `php artisan test` against an isolated test DB; for database migrations ask authorization first. Run `npm run build` for frontend.
5. Fix actual test/build errors. Add tests for authorization, event invitations, role scoping and task ordering.
6. Deliver concise status: implemented / failed / untested, exact commands, files changed and risks.
7. Next, implement merchant dashboard, branches/employees/products/services/orders/bookings with tenant isolation. No real POS payments yet.

## Design principles
One reusable tenant-aware business core with configurable per-activity templates, not 17 separate codebases. Build robust order/event linkages. Never trust browser-provided `store_id` or member role alone.
