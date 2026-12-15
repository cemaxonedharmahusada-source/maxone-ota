# MAXONE OTA — Stage 5.4 DOKU Sandbox Readiness

**Decision: BLOCKED for provider end-to-end testing.** Local code checks passed, including a shared callback dispatcher and restaurant status inquiry. Sandbox credentials are not configured in the checked environments, Apache's effective environment was not verified, and no approved public callback endpoint or DOKU Back Office callback configuration is available.

No DOKU request, database write, migration, expiry worker, tunnel, deployment, or Live-mode operation was performed. No active booking, order, payment, customer, or inventory data was accessed or changed.

## Verified

- `config/payment.php` reads DOKU credentials from process environment and defaults to Sandbox when no mode is supplied. The payment-config load-order test set synthetic credentials in its own PHP process and passed; no real credential was used.
- The admin panel retains Sandbox/Live selection and does not accept or display credential values. The panel reports only whether the expected environment variables are present.
- Current process, Windows User, and Windows Machine scopes did not contain DOKU mode or credential variables. Two running `httpd.exe` processes are owned by `DESKTOP-SQ6O88L\itmax`. Their inherited environment could not be inspected safely, so Apache's effective DOKU variables remain unverified.
- Source review found signed DOKU Checkout requests, signature-verified callback handling, invoice/amount validation on callbacks and room status inquiry, event fingerprints for duplicate callback handling, and idempotent checkout guards.
- Room payment status inquiry is authenticated and CSRF-protected. The follow-up implementation adds a session/CSRF-protected, rate-limited manual DOKU status inquiry for unresolved restaurant receipts; the new restaurant action is restricted to Sandbox mode and Sandbox orders. Legacy orders without a known provider profile still require manual provider-side reconciliation.
- The Sandbox configuration loader test, helper/lifecycle tests, and all other listed local tests passed. No provider credentials or personal data were printed.

## Issues found and local fixes

| Priority | Status | Finding | Change |
|---|---|---|---|
| P1 | Fixed locally | Checkout `FAILED` was treated as a final failure in room and restaurant transitions. DOKU Checkout can report `FAILED` while the customer can still retry another payment method; treating it as final could release inventory or incorrectly settle an order. | Ignore `FAILED` as non-final; preserve current payment/booking state and do not reconcile or claim an attempt transaction ID. |
| P1 | Fixed locally | Checkout accepted a payment URL without verifying the response's echoed invoice and amount. | Validate both echoed fields before accepting the payment URL. A mismatch now remains unresolved and does not return the URL. |
| P1 | Fixed locally | A local/non-HTTPS callback could be omitted for room checkout or sent for restaurant checkout, allowing an order to be created without a usable automatic notification. | Require an HTTPS callback candidate before creating a new room booking/order. Local HTTP, localhost, private IP, reserved local suffixes, and DOKU-owned hosts are rejected. URL syntax checks do not prove DNS reachability or TLS validity. |
| P1 | Fixed locally | Room and restaurant callbacks used different default paths, complicating DOKU's configured-path requirement. | Both checkouts now use `/api/doku-payment-notification.php`; the dispatcher routes by strict invoice prefix, then the existing handlers independently verify the provider signature and apply idempotent state transitions. |
| P2 | Fixed locally | Restaurant orders had no provider status inquiry when a notification was delayed or lost. | Added a session/CSRF-protected, rate-limited manual inquiry action on unresolved Sandbox receipts. The API validates the DOKU response invoice and amount and records the result through the existing event/idempotency lifecycle; Live-profile queries are rejected. |

## Remaining blockers and risks

1. **DOKU Back Office callback path is unverified.** Both checkouts now use `/api/doku-payment-notification.php`, which routes to existing handlers. DOKU's override-notification guidance requires the override path to match the configured Back Office notification path. No Back Office settings were inspected or changed; configure and verify the same path there before testing.
2. **No publicly reachable HTTPS callback endpoint is configured or tested.** The new local check is only a defensive URL-shape check; it does not establish public DNS resolution, endpoint reachability, certificate validity, or DOKU acceptance. No tunnel or external exposure was created.
3. **Sandbox credentials are absent from the checked process/User/Machine environments.** The current Apache process environment cannot be inferred from those checks. No request was made to test authentication.
4. **The MariaDB integration fixture was not run.** `MAXONE_TEST_DB_HOST`, `MAXONE_TEST_DB_USER`, and `MAXONE_TEST_DB_PASSWORD` were absent. `tools/test-restaurant-payment-isolated.php` was not pointed at the active database and was not run. Concurrency/idempotency behavior and the new status inquiry's database write path therefore remain unverified in this pass.

## Safe credential setup (manual; not performed)

- Obtain Sandbox-only Client ID and Secret Key from the authorized DOKU Sandbox account. Do not use Live credentials.
- Supply `DOKU_SANDBOX_CLIENT_ID`, `DOKU_SANDBOX_SECRET_KEY`, and `DOKU_MODE=sandbox` to a **new** Apache process through a protected secret manager or a non-logged, process-scoped environment setup. Launch XAMPP/Apache from that same environment so the child process inherits the values; restart the already-running Apache processes first.
- Do not put Secret Keys in `.env`, PHP source, command-line arguments, shell history, reports, or the admin form. Process environment values remain accessible to processes running under the same Windows account; protect that account and do not capture the setup session in a transcript.
- Use the admin panel's configured/not-configured indicators to confirm availability; they do not reveal credential values. Keep the environment in Sandbox.

## Callback and E2E preparation (approval required)

1. Select an approved, publicly reachable HTTPS endpoint and confirm its TLS certificate and DOKU reachability. Do not create a tunnel or expose the local server without explicit approval; current DOKU notification guidance must be followed, including its restrictions on tunnel domains.
2. Configure `/api/doku-payment-notification.php` as the matching notification path in DOKU Back Office. Verify callback reachability only after explicit approval.
3. Provision a disposable MariaDB schema whose name follows `maxone_ota_restaurant_test_*`, with only fixture schema/data. Set test-only DB variables and run `tools/test-restaurant-payment-isolated.php`; never target `maxone_ota`.
4. After the above checks and explicit user approval, run a Sandbox-only transaction and verify callback signature, invoice/amount binding, duplicate delivery, status transition, and manual status inquiry. No such transaction was run in this stage.

## Tests and checks run

Passed:

- PHP syntax lint: all 68 PHP files (excluding `vendor` and `node_modules`); zero syntax errors.
- `tools/test-payment-config-load-order.php`
- `tools/test-doku-room-payment-helpers.php`
- `tools/test-room-payment-lifecycle.php`
- `tools/test-restaurant-payment-lifecycle.php`
- `tools/test-room-promo-rules.php`
- `tools/test-room-booking-amenities.php`
- `tools/test-dedge-sync-gate.php`
- Restaurant status inquiry browser script syntax check via Node.js.
- `git diff --check` (no whitespace errors; Git emitted only an existing line-ending notice for `database.sql`).

Not run:

- `tools/test-restaurant-payment-isolated.php` — no dedicated fixture configuration was available.
- Any Sandbox or Live provider request, real Apache checkout, public callback, or DOKU Back Office configuration check.

## Changed files

- `includes/doku-checkout.php`
- `includes/room-payment-lifecycle.php`
- `includes/restaurant-payment-lifecycle.php`
- `api/room-checkout.php`
- `api/room-payment.php`
- `api/room-booking-status.php`
- `api/doku-payment-notification.php`
- `api/restaurant-checkout.php`
- `api/restaurant-payment.php`
- `api/restaurant-payment-status.php`
- `tools/test-doku-room-payment-helpers.php`
- `tools/test-room-payment-lifecycle.php`
- `tools/test-restaurant-payment-lifecycle.php`

The worktree already contained numerous unrelated changes from earlier stages. They were left untouched. No commit or push was made.
