# MAXONE OTA — Implementation Progress

## Status

Room-booking payment lifecycle changes and the restaurant payment hardening are implemented locally. The project is **not ready for end-to-end payment testing or launch**. The DOKU Sandbox integration cannot currently be exercised because valid Sandbox credentials and an HTTPS public callback URL are not configured.

## Stage 3.1 — Critical restaurant payment state review

- Corrected valid late SUCCESS handling: `payment_status` becomes `paid`, while `order_fulfillment_status` becomes `manual_review`. On-time SUCCESS leaves fulfillment `pending`; no callback marks fulfillment completed or triggers a refund.
- Callback payment updates now preserve provider events transactionally, keep the original transaction ID, retain `paid_at`, and store the provider transaction date in UTC when supplied. Invalid signature or amount is rejected before event/state writes.
- Orders without valid receipt-session hash evidence are treated as `legacy_unknown`, even when the database row says `sandbox`. Existing guest-owned receipts remain available to the authenticated owner; anonymous legacy access shows a manual hotel-support recovery path.
- Added the unexecuted additive migration `migrations/20261207_1347_restaurant_payment_state_review.sql`. It adds nullable fulfillment state (so existing order rows are not assigned a fulfillment value) and changes only the provider-profile default. No migration was applied to active `maxone_ota`.
- Active database remains on provider-profile default `sandbox` and has no fulfillment column; checkout and callback now fail closed with HTTP 503 until the migration is reviewed and applied. The two existing restaurant rows, zero payment events, and five room holds were unchanged.
- PHP lint passed for all six touched PHP files; lifecycle unit tests and the isolated MariaDB migration/state suite passed. No DOKU request was made.
- Full details: [AI_STAGE3_1_CRITICAL_REVIEW.md](./AI_STAGE3_1_CRITICAL_REVIEW.md).

## Stage 3 — Restaurant payment hardening

- Restaurant checkout now requires an idempotency key and hashes a canonical payload. Same-key/same-payload retries reuse the invoice; payload changes are rejected. A database scope lock serializes retries and unresolved provider transactions block new checkout attempts.
- Ambiguous provider outcomes (transport failure, HTTP non-2xx, invalid JSON, or invalid payment URL) remain `unknown`. A valid Sandbox payment URL is saved only while the order remains unresolved.
- New orders store their Sandbox profile and a hash of a random 256-bit receipt-session access secret. The raw secret is kept only in the PHP session; receipt/status access requires that session or the owning authenticated guest account.
- DOKU callbacks validate the order-specific provider profile, signature, invoice, and amount; they lock the order and write a unique event fingerprint in the same transaction. Transaction-ID mismatch and late SUCCESS are recorded as review anomalies. The original Stage 3 behavior for late SUCCESS has been superseded by Stage 3.1, which records payment as `paid` and fulfillment as `manual_review`.
- FAILED, EXPIRED, VOIDED, and REFUNDED are mapped as provider facts. A failure cannot downgrade a paid order; REFUNDED is recorded without requesting a refund.
- The restaurant admin list no longer links by invoice alone and displays legacy-profile and provider-event anomalies.
- Added `migrations/20261208_harden_restaurant_payments.sql`, `includes/restaurant-payment-lifecycle.php`, `tools/test-restaurant-payment-lifecycle.php`, and `tools/test-restaurant-payment-isolated.php`.
- Final isolated MariaDB fixture run passed: migration and repeatability, schema default (`legacy_unknown`) and support tables, same-key retry/payload mismatch, concurrent checkout (one created, one reused), unresolved-checkout blocking, callback deduplication under concurrency (one event, one duplicate), late SUCCESS, profile separation, transaction-ID mismatch, and receipt checks. The fixture and temporary files were removed. No DOKU request was made.
- Important schema-history note: the restaurant migration had already been applied to active `maxone_ota` in preceding work before the Stage 3 instruction prohibited active migration before reporting. The applied schema contains the three restaurant support tables and added columns. Its `provider_profile` default remains `sandbox`; existing two orders still have no receipt-session hash and are treated as legacy by application logic. No Stage 3 fixture data or test callback events were written to the active database. No further migration was applied during Stage 3.

## Implemented

- Room checkout now requires an idempotency key and hashes the canonical booking payload. Reusing the same key returns the existing booking; a different payload with that key is rejected.
- A guest cannot create another DOKU room checkout while a previous DOKU transaction remains unreconciled. Ambiguous gateway outcomes remain `unknown` instead of being marked failed.
- Room holds use `UTC_TIMESTAMP()` as the authoritative deadline. Active `pending` and `unknown` holds are included in availability calculations.
- Added shared payment-state transitions for on-time success, late success, provider failure/expiry, refund facts, and transaction-ID mismatches.
- Room callbacks and status checks validate invoice and amount, serialize changes with booking row locks, and record idempotent provider events. Late success becomes `paid + manual_review`; it does not confirm the booking or trigger a refund.
- Added a hold-expiry CLI worker. It is idempotent, serializes concurrent worker runs, and has a read-only `--dry-run` mode. It does not update inventory counters.
- Added a fail-closed admin manual-review page. It requires `room_booking.manual_review`, checks capacity while holding the room row lock, audits approvals and capacity denials, and never confirms a booking when capacity is insufficient.
- The local simulation payment path now checks its deadline using database UTC and cannot confirm after expiry.
- Updated the room checkout frontend to reuse an idempotency key for retries and route ambiguous outcomes to the payment-status page.

## Files created or changed

- `api/room-checkout.php`
- `api/room-payment.php`
- `api/room-booking-status.php`
- `includes/room-booking.php`
- `includes/room-payment-lifecycle.php`
- `includes/admin-permissions.php`
- `admin/room-manual-review.php`
- `admin/layout-header.php`
- `room-payment-status.php`
- `room-test-payment.php`
- `assets/app.js`
- `migrations/20261207_add_room_payment_lifecycle.sql`
- `database.sql`
- `tools/expire-room-holds.php`
- `tools/test-room-payment-lifecycle.php`
- `tools/test-room-promo-rules.php`

## Database migration

Applied `migrations/20261207_add_room_payment_lifecycle.sql` to the authorized local `maxone_ota` MariaDB database. The additive migration adds room checkout idempotency fields, manual-review and provider-reconciliation fields/indexes, and the `room_payment_events`, `admin_permissions`, and `room_booking_admin_audit` tables. No tables or existing rows were deleted or reset.

MariaDB reported expected duplicate-object notes when the migration was rerun to add the later reconciliation field; it exited successfully and the schema was verified. The project has no verified protected backup available, so the active database should still be backed up before further risky changes.

No expiry worker update was run. Its dry-run reported **5** expired pending/unknown holds; a separate read-only count remained **5**. These rows were left untouched pending inspection.

## Verification actually run

- PHP CLI: PHP 8.0.30.
- PHP syntax lint: passed for all 61 PHP files.
- `tools/test-doku-room-payment-helpers.php`: passed.
- `tools/test-room-booking-amenities.php`: passed.
- `tools/test-payment-config-load-order.php`: passed.
- `tools/test-dedge-sync-gate.php`: passed.
- `tools/test-room-promo-rules.php`: passed.
- `tools/test-room-payment-lifecycle.php`: passed.
- `node --check assets/app.js`: passed.
- Expiry worker `--dry-run`: passed; reported 5 candidate holds without changing them.
- Read-only MariaDB checks: version 10.4.32; relevant tables use InnoDB; transaction isolation is REPEATABLE-READ; a `SELECT ... FOR UPDATE` inside a transaction succeeded and was rolled back.
- Migration schema verification: passed.

The test suite did not include HTTP-level callback, true concurrent checkout, or end-to-end payment tests. `tools/selftest.php` was not run.

## Database, configuration, and external services

- Database changed: **yes**, additive migration only.
- Source code changed: **yes**, as listed above.
- DOKU configuration changed: **no**.
- DOKU transaction created: **no**.
- Windows Task Scheduler changed: **no**.
- Git initialized or committed: **no**.
- Secret values are not included in this report.

The local DOKU configuration selects Sandbox mode, but valid Sandbox client credentials are not configured. Neither the configured callback URL nor public base URL is HTTPS. The cURL extension is available. Therefore Sandbox transaction tests and callback verification remain blocked.

## Remaining blockers and risks

1. **Backup/recovery:** a protected, complete project and database backup has not been verified. No restore-check was performed.
2. **Sandbox readiness:** provide valid Sandbox credentials through the protected configuration mechanism and an HTTPS callback URL reachable by DOKU. Do not use Production credentials.
3. **Admin authorization:** `admin_permissions` currently has no grants. The review route correctly denies access until an operator grants `room_booking.manual_review` to a specifically authorized admin. No permission-grant UI or grant was created.
4. **Existing expired holds:** inspect the five expired pending/unknown records before running the worker; running it would update booking/payment statuses.
5. **Concurrency:** test parallel checkout, callback-versus-expiry, and manual-confirmation races against isolated test data before operational use.
6. **Integration/regression:** exercise DOKU callbacks for SUCCESS, FAILED, EXPIRED, VOIDED, and REFUNDED; verify signatures and transaction reconciliation end-to-end.
7. **Worker scheduling:** only after worker testing and approval, configure Windows Task Scheduler to run it every minute and verify safe logs and exit codes.
8. **Broader audit:** remaining admin CRUD/permissions, upload handling, and other public/API flows have not been comprehensively re-audited. Restaurant DOKU Sandbox callback and receipt redirects still need end-to-end verification.

## Readiness decision

The core room payment state and inventory-hold changes are locally implemented and unit-tested, but the absence of a verified backup, unassigned admin permission, five unreviewed expired holds, missing Sandbox credentials/HTTPS callback, and untested concurrency leave this project **not ready for full payment acceptance, production preparation, or launch**.
