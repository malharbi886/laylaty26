# Laylaty Next — Experience & Commerce v1.1

This release upgrades the initial foundation to an **operational service-request journey**. It does **not** introduce real payments, invoices, booking inventory, or a production hall-booking engine.

## What is implemented

- Public store details and paginated active catalogs for **approved stores only**.
- Merchant catalog setup: service/product/rental/package, indicative price, description, visibility; manager and owner role checks.
- New customer service request tied to a **customer-owned event** and optionally one matching event task.
- Transaction-safe status transitions `new → confirmed → in_progress → completed` or `new → declined`; customer cancellation allowed from new/confirmed only.
- Automatic task completion on merchant confirmation; reversal on cancellation **only if the request auto-completed it**, preserving another active accepted request if present.
- Idempotent request creation with client-supplied UUID key to avoid accidental duplicate submissions.
- Public catalog search by store name/description and category; debounce, server pagination and loading states.
- Customer order tracking and merchant workbench with RTL accessible layout, status labels, loading/empty/error states.
- Feature tests for tenant isolation, idempotency, state transitions, cross-event task IDs, unapproved stores, and hall exclusions.

## Non-negotiable boundaries

1. **A service request is NOT a confirmed venue slot**. The status 'confirmed' means the merchant accepted the enquiry; no resource calendar or real-time availability is implemented.
2. Event budget and indicative prices are informational only; there is no cash balance, escrow, card charging, or real wallet.
3. Hall activity cannot use this service-request endpoint; existing hall reservations must be integrated separately.
4. Do not execute database migrations on production. Run on a fresh, isolated test database after backups and review.
5. A store cannot expose public products until an administrator approves it. Admin approval UI remains a future separate milestone.
6. Existing branch `main`, the original mobile app and hall program are untouched by this release.

## Upgrade sequence

1. On an isolated dev machine, initialize Laravel 13 + Sanctum and copy `api-overlay/` into the new runtime using `scripts/install-local.sh`; run migrations on a **new development DB only**.
2. Seed `FoundationSeeder`; create separate sample users, merchants, and events.
3. Run `php artisan test --filter=Laylaty` and review any failures. In `frontend/`, run `npm ci && npm run build` (npm install first if no lockfile).
4. Start Laravel API on `127.0.0.1:8000` and frontend on `127.0.0.1:5173`.
5. Approve a sample store only inside the test database (administrative tooling is not built). Create catalog items and walk through one customer request end-to-end.
6. Confirm cancelling an accepted request reopens its linked task only when appropriate; verify a collaborator cannot create purchases for another user's event.

## Future work required to rival established platforms

Priority 1: production-ready Laravel scaffold, CI passing on MySQL, secure admin merchant approvals, role/branch isolation, logs, backups, accessible UX QA.

Priority 2: resource availability and collision-free calendars, contracts, tracked order execution, inventory and supplier operations, per-store POS, shifts, double-entry general ledger with audited transactions, ZATCA-compliant invoicing where applicable.

Priority 3: separate merchant payment gateways, Laylaty Connect/WhatsApp, existing hall booking API integration, analytics and reporting, mobile apps, custom store domains, performance testing and observability.

Performance targets are **proposals**, not verified results: 95th-percentile API response below 300 ms for common read paths on representative load, mobile Core Web Vitals LCP under 2.5 s and zero critical accessibility violations in measured key journeys.
