# Local-only merchant signup + admin review demo

This demo now connects the registration page and admin workflow **through one localhost-only PHP endpoint**:
`demo-server/index.php` -> `src/DemoPersistentMerchantApplications.php`.

## Use on a development computer (not on Bluehost)

Requirements: PHP CLI 8.2+, writable temporary directory, a terminal.

From the repository root:

```sh
LAYLATY_LOCAL_DEMO=1 php -S 127.0.0.1:8765 -t laylaty-ai/saas/demo-server
```

Open `http://127.0.0.1:8765/`.

Safety gates: nothing runs without the explicit demo-mode flag `LAYLATY_LOCAL_DEMO=1`;
requests carrying proxy headers (`X-Forwarded-For`, `X-Real-IP`, `Forwarded`, ...) are refused;
switching to the synthetic admin role requires a random per-session token embedded in the page;
error details are written to the server log only; the CSP nonce is random per request.

- Switch to **synthetic merchant**.
- Enter a fictional business name; tick one or more of the five services; submit.
- Switch to **synthetic administrator**; approve or reject. A rejected application is never activated.
- After approval, activate only a selected service; return to merchant mode to observe the persisted state.
- A local JSON demo file is written to the operating system's temporary directory as `laylaty-merchant-demo-local.json`, or into `LAYLATY_DEMO_STORAGE_DIR` when explicitly configured. This file is not user or production data.

Windows PowerShell variant:
```powershell
$env:LAYLATY_LOCAL_DEMO = "1"
php -S 127.0.0.1:8765 -t laylaty-ai/saas/demo-server
```
PHP must already be installed and present in PATH.

## Automated tests
```sh
php laylaty-ai/saas/tests/demo_persistent_merchant_applications_test.php
python3 laylaty-ai/saas/tests/test_local_merchant_http.py
```
The HTTP test starts its own localhost PHP process with a temporary storage directory and verifies
CSRF rejection, selected-service signup, approval, selective activation, stale action rejection,
audit persistence and recovery after a PHP process restart.

## Security boundaries — critical
**Do not deploy this server, expose its port, use real identities, or enter real customer documents.**

- Role switching is intentionally unauthenticated for demo purposes.
- There are no real user sessions / MFA / identity verification / SQL persistence / encrypted documents.
- CSRF tokens prevent some mistakes but do not replace authentication.
- This standalone local prototype is not wired to the branded four-step HTML registration mockup or the current Laylaty production stack.
- Provider credentials, subscriptions, payments and WhatsApp remain disconnected.
- The localhost safeguard explicitly rejects non-local clients/Host headers unless an operator deliberately removes the protection; do not remove it.
- The temporary demo file is retained to demonstrate persistence. Back up or clean **only test-owned temporary data** separately; never delete historical GitHub fixtures.
- Use a secure auth server and verified admin role for production. Deploy code only after inspection of the real Laylaty backend and isolated staging setup. Do not apply database migrations to the existing site without approval.

The new code does not touch existing Laylaty website, merchant databases, or any earlier fictional test accounts/conversations.
