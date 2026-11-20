# Laylaty Next — Merchant Core v2 development handoff

Branch: `codex/laylaty-merchant-core-v2` (created from `codex/laylaty-next-foundation-v1`).
This is **source code under development**, not a verified build or a deployable production release.

## Implemented source

- Merchant workspace in `frontend/src/MerchantWorkspace.tsx`: branches, products/services, staff, orders and bookings.
- Customer store detail/request screen in `frontend/src/CustomerStore.tsx`.
- Customer status tracking page in `frontend/src/MyRequests.tsx` (`/requests`).
- New store-scoped Laravel API controllers for merchant operations, staff, orders and bookings.
- New migration `2026_11_20_000500_create_merchant_operations.php` and Eloquent models.
- Tenant and state-transition feature tests: `tests/Feature/LaylatyMerchantOperationsTest.php`.
- Public stores must be approved. Item creation is blocked for halls. Halls use booking requests instead of POS.
- Financial totals are **quotes/estimates only**. No captured payment, wallet balance, tax invoice, or accounting entry exists.

## Endpoints

Public:
- `GET /api/v1/stores/{store}`
- `GET /api/v1/stores/{store}/items`

Authenticated customer:
- `GET /api/v1/my/orders`
- `POST /api/v1/stores/{store}/orders`
- `GET /api/v1/my/bookings`
- `POST /api/v1/stores/{store}/bookings`

Merchant owner or authorized manager:
- `GET|POST /api/v1/my/stores/{store}/branches`
- `PATCH /api/v1/my/stores/{store}/branches/{branch}`
- `GET|POST /api/v1/my/stores/{store}/items`
- `PATCH /api/v1/my/stores/{store}/items/{item}`
- `GET /api/v1/my/stores/{store}/orders`
- `PATCH /api/v1/my/stores/{store}/orders/{order}/status`
- `GET /api/v1/my/stores/{store}/bookings`
- `PATCH /api/v1/my/stores/{store}/bookings/{booking}/status`

Owner only:
- `GET|POST /api/v1/my/stores/{store}/staff`
- `PATCH /api/v1/my/stores/{store}/staff/{staff}`

## Critical safety boundaries

- Do not deploy to Bluehost or alter the existing Laylaty applications.
- Do not run any database migration/seed or use real credentials unless a test database has been verified and authorization given.
- Do not enable live payments; customers pay merchants directly, outside this system.
- Orders: `new → confirmed → in_production → ready → delivered`, optional cancellation from `new` and `confirmed`.
- Bookings: `requested → confirmed → completed` with cancellation allowed from requested or confirmed. Confirmations serialize on the store row and reject time collisions for the same branch.
- Store/member/branch identifiers from the browser are checked against server-side permissions and store membership.
- Additional required work: store activity templates, stock, fiscal accounting, POS shifts, tax invoices, enterprise admin review, notification pipeline, subscription billing, hall commission bookkeeping, audit trail, schedule timezone/recurrence policy, payment processor per merchant, legacy app integration, and production monitoring.

## Testing status as of 2026-11-20

**Not executed in this environment:** Laravel runtime, Composer install, MySQL/SQLite migrations, PHPUnit and TypeScript full typecheck/Vite build. PHP and React code was reviewed statically, but no runtime success is claimed.

Before proceeding, provision a fresh isolated Laravel runtime and an explicitly approved disposable database, then run:
```bash
php artisan route:list --path=api
php artisan test --filter=Laylaty
npm install
npm run build
```
Review the SQL migration on a test DB before running it. Keep production resources untouched.
