# Merchant onboarding — persistent demonstration

The first rollout is for Laylaty merchants, with five independent service choices displayed **at registration**. Choosing a service only requests access, and approval does not turn services on automatically.

## Demo implementation
- `src/DemoPersistentMerchantApplications.php` uses a local exclusive file lock for a JSON snapshot.
- It stores the selected services and request state; a reopened instance can read it.
- Pending applications can be reviewed only by trusted *simulated* admin IDs.
- Approval/rejection uses optimistic version checks and writes an audit trail.
- Activation requires a second admin action on a selected service and an approved request.
- The test stores **only fabricated identities and company names**, then deletes its own temporary test file on completion. It does not affect older synthetic fixtures.

Run: `php laylaty-ai/saas/tests/demo_persistent_merchant_applications_test.php`.

## Proposed production SQL
`database/merchant_onboarding_mysql_proposal.sql` is a schema draft, **not executed**.
A real implementation additionally needs a secure authenticated merchant signup endpoint, admin RBAC,
tenant-bound transactions, required-document storage outside webroot, virus scanning, privacy retention,
billing/terms handling per service, audit logging and a reliable provisioning queue.

## Important limitations
The demo storage is not a real multi-user server and caller-supplied merchant/admin IDs are **not secure authentication**. Do not accept these from public HTTP requests as proof of ownership. The existing HTML signup and admin pages are illustrative and **not wired** to this persistent demo backend. No application data is sent to Laylaty, no real accounts have been created, and no production database or website files have been modified.
