# MAXONE OTA — Stage 5.3 Credential Cleanup Report

**Decision: COMPLETED — requested credential fields removed; Sandbox preserved.**

## Summary

The Stage 5.2 recovery point was re-verified. After the user selected “Fix all issues,” the integration-key ACL was restricted and PHP decryption was verified before updating the database. Only the six requested legacy DOKU credential fields were removed from the encrypted payment configuration.

No order, booking, customer, payment, or inventory data was changed. No DOKU request, refund, migration, or Live-mode operation was performed.

## Backup and recovery-point verification

- Backup: `C:\Users\itmax\AppData\Local\MAXONE-OTA\database-backups\maxone_ota_full_20261207T155922.dpapi`
- Manifest: the matching `.dpapi.manifest.json` file.
- Current backup SHA-256: `821EE08B74D99B7F483A4CB8FAEA60B0A2B20BDB3CD02E0D28201129E48564D5`; it matches the manifest.
- DPAPI `CurrentUser` decryption succeeded. The decrypted dump contains 25 `CREATE TABLE` definitions.
- The manifest records a successful fixture restore with table counts, schema, columns, indexes, and foreign-key mappings/rules matched. It also records successful decryption of the fixture integration configuration and that the fixture database was dropped after testing.
- The backup and manifest ACLs list only `DESKTOP-SQ6O88L\itmax`.
- This verifies the file-level DPAPI protection and ACL evidence; it does not establish BitLocker/volume encryption.

## Integration-key ACL remediation

The initial ACL inspection found inherited allow rules for:

- `BUILTIN\Users`: Read and Execute.
- `NT AUTHORITY\Authenticated Users`: Modify.

These broad permissions could allow unintended users to read the key or modify it. Two observed `httpd.exe` processes run as `DESKTOP-SQ6O88L\itmax`.

The inherited ACL was removed and replaced with explicit access for `DESKTOP-SQ6O88L\itmax` (Read), `NT AUTHORITY\SYSTEM` (Full Control), and `BUILTIN\Administrators` (Full Control). Inheritance is now protected, and no allow rule for `Users`, `Authenticated Users`, or `Everyone` remains. PHP CLI successfully decrypted the configuration after this change.

## Payload and runtime checks

PHP CLI was run with `HB_APP` defined before loading `config/payment.php`. It successfully read and decrypted `integration_settings.payment_config_encrypted`. No secret values were printed.

| Target field | Non-empty before cleanup |
|---|---|
| `DOKU_CLIENT_ID` | Yes |
| `DOKU_SECRET_KEY` | No |
| `DOKU_SANDBOX_CLIENT_ID` | Yes |
| `DOKU_SANDBOX_SECRET_KEY` | Yes |
| `DOKU_LIVE_CLIENT_ID` | No |
| `DOKU_LIVE_SECRET_KEY` | No |

The checked Production-named credential aliases were also absent before cleanup. The stored and effective DOKU mode are both `sandbox`. The configuration sanitizer filters these legacy credential keys from its returned payment settings.

After cleanup, PHP decrypted the stored payload and confirmed that none of the six requested fields or the checked Production aliases remain. Stored and effective mode remain `sandbox`. Other settings and non-payload columns in `integration_settings` were compared and remained unchanged.

The application's save function updates the `updated_at` timestamp automatically. An initial transactional attempt detected that incidental timestamp change and rolled back. The successful transaction used the same application save/encryption function, restored the pre-existing timestamp within the transaction, verified the full row and all other table fingerprints, and then committed.

The PHP CLI environment had no DOKU credential variables, no `DOKU_MODE`, and no `MAXONE_CONFIG_KEY`; the local integration key file was used for this read. The DOKU credentials therefore were not available to the CLI runtime, and successful Sandbox authentication with the provider was not tested. No claim is made about environment variables already present in the running Apache processes.

Source inspection confirmed that the admin Sandbox/Live mode selection remains present and that the panel states credentials are environment-only rather than accepting or storing them. Live mode was not enabled.

## Tests and checks actually run

Passed:

- `tools/test-payment-config-load-order.php`
- `tools/test-doku-room-payment-helpers.php`
- `tools/test-room-payment-lifecycle.php`
- `tools/test-restaurant-payment-lifecycle.php`
- `tools/test-room-promo-rules.php`
- `tools/test-room-booking-amenities.php`
- PHP read-only decryption and Sandbox-mode check.
- Backup hash comparison and DPAPI decryption check.
- Post-cleanup decryption: all targeted credential fields absent; Sandbox mode retained.
- Database comparison: all other tables unchanged; non-payload `integration_settings` columns unchanged.
- Post-change ACL check: protected inheritance and no broad user-group allow rules.
- Admin source check: Sandbox/Live selector present; credential input fields absent.

Not run:

- `tools/test-restaurant-payment-isolated.php`: the dedicated `MAXONE_TEST_DB_*` environment was absent. It was not pointed at the active database.
- A Sandbox provider transaction or live Apache request using provider credentials.

Four readable local log files in the checked Apache, PHP, and project log locations were scanned in memory for the non-empty legacy credential values. No matches were found. This is limited to those files and locations; it is not proof that all logs or backups are free of historical values.

## Database effect

The active database change was limited to `integration_settings.payment_config_encrypted`. The update used an application transaction and encrypted-config save function. Before commit, the decrypted payload was compared against the original with only the target fields removed; the Sandbox mode was retained; all other columns in the row and all fingerprints for the other 24 tables were unchanged. The final verification confirmed all six requested fields absent. No booking, order, customer, payment, or inventory table changed.

## Remaining manual actions

1. Configure Sandbox credentials in the protected environment used by PHP/Apache. The current CLI environment had no DOKU credential variables, so provider authentication was not verified. Do not enable Live.
2. If desired, provision a dedicated `maxone_ota_restaurant_test_*` fixture and run `tools/test-restaurant-payment-isolated.php` against that fixture only.
3. Keep the DPAPI backup and manifest protected. Their hashes and prior restore evidence were verified; BitLocker/volume encryption remains unverified.

