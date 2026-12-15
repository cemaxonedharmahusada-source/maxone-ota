# MAXONE OTA — Stage 5.1 DOKU Credential Security Remediation

Date: 7 December 2026

## Result

Local runtime hardening is complete. DOKU credentials are sourced from the PHP process environment; legacy DOKU credential keys are stripped from payment settings before callers receive the decrypted configuration. Sandbox remains the development default, and the admin Sandbox/Live selector is preserved. Live was not activated.

Legacy DOKU values may still exist in the encrypted `integration_settings.payment_config_encrypted` payload. They were not deleted: no verified full-database backup and restore point is available. The previously documented DPAPI snapshot covers cancellation/order scope only and is not sufficient authorization for changing this payload.

## Stage 5.1 changes

| File | Change |
|---|---|
| `includes/integration-settings.php` | Added payment-config sanitization for DOKU Client ID/Secret Key-shaped keys, including generic, Sandbox, Live, and Production names. The loader still decrypts the envelope to retain non-secret settings, but strips credential-shaped keys before returning the configuration. |
| `.env.example` | Sets `DOKU_MODE=sandbox`; credential values remain blank and are documented for protected process environment use. |
| `tools/test-payment-config-load-order.php` | Tests removal of legacy DOKU credential keys, preservation of non-secret Sandbox settings, rejection of Secret Keys from `.env`, environment-only profile credentials, and Sandbox default. Its temporary fixture is created under `tools/` and removed after the test. |
| `AI_STAGE5_1_DOKU_SECURITY_REPORT.md` | This report. |

Earlier Stage 4.3 local hardening remains in the worktree: `config/payment.php` uses environment credentials, `includes/env.php` rejects nonempty DOKU Secret Keys in `.env`, and `admin/payment-settings.php` omits DOKU credentials from its form and save payload. These pre-existing changes were not overwritten.

## Configuration and legacy locations

- **Runtime:** `config/payment.php:69-75,132-145` selects Sandbox by default and obtains DOKU profile credentials from environment values. Non-secret settings such as URLs and mode may still come from the encrypted settings row.
- **Admin:** `admin/payment-settings.php:395-398` retains the Sandbox/Live switch. Credential status is shown without printing values, and the form does not accept or persist DOKU credentials.
- **Environment files:** `.env.example:1-9` contains no credential values. The local `.env` has an empty `DOKU_MODE` and empty DOKU Secret Key entries. The PHP/Apache process environment was not independently inspected, so its live credential state is unverified.
- **Encrypted database payload:** `database.sql:24` defines `integration_settings.payment_config_encrypted`; `includes/integration-settings.php:7,129-153` maps, sanitizes, and loads it. Stage 4.4’s read-only inspection found the active payload had Sandbox credentials and Sandbox mode, with no Live credential fields. The payload itself remains unchanged.
- **Git history:** historical DOKU config fields are located in `config/payment.php` at lines 61-88 in commits `35b25e38171d51072fbbcc3198e32f53266570a0` and `a376c23dda5e9b0f5dc55be71235b314fc5fc75d`; an earlier config revision `0aea4004a9ae9cb9f88d7fdd1e650f8dc12a8668` has DOKU key declarations at lines 32-37 and references at 70-75. No values are reproduced here.

**Verification limitation:** earlier Stage 4 reports identified nonempty literal credential values in Git at the lines above. A fresh, value-redacted review of the currently reachable commit blobs did not reproduce nonempty literal Secret Key fallbacks there; those blobs show DOKU config references and stored/environment fallback paths. The previous finding cannot be independently reconciled from the current repository state. Treat any historically exposed keys as potentially compromised and have the DOKU account owner check them through the official dashboard.

## Database and backup decision

- No database writes, payload deletion, migration, payment request, or Live activation occurred.
- Stage 4.2 documented that no encrypted, ACL-restricted full-database backup/restore target was verified. No Stage 4.5+ verified full-database backup was found among the available stage reports. The order/cancellation-scoped DPAPI snapshot is insufficient for this change.
- Existing encrypted DOKU credential fields are **DEFERRED**, not considered removed. The loader now prevents those fields from being returned to payment/admin callers.

### Safe cleanup procedure after backup approval

1. Create a full database backup on a verified encrypted destination with restricted ACLs; record and verify its hash, then restore it to an isolated test database. Preserve the matching `MAXONE_CONFIG_KEY` securely and verify the restored payment settings can be read.
2. In a controlled maintenance window, remove only the six DOKU credential keys from the decrypted payment configuration in memory. Preserve `DOKU_MODE`, URLs, timeout/expiry values, callback settings, and unrelated provider profiles.
3. Re-encrypt and save through an approved controlled path, then verify by loading the row that those six credential keys are absent and mode remains Sandbox. Emit only key-presence flags, never values.
4. Keep a tested restore path until verification and business review are complete. No database cleanup should occur before these criteria and explicit operational authorization are satisfied.

## Manual configuration and operations

1. Supply only `DOKU_SANDBOX_CLIENT_ID` and `DOKU_SANDBOX_SECRET_KEY` through the protected PHP/Apache process environment for development. Keep `DOKU_MODE` unset or set to `sandbox`; do not put Secret Key values in `.env`, source, or admin fields.
2. Keep the admin mode switch available, but leave the system on Sandbox. Do not configure or activate Live until the account owner authorizes it and verifies its separate credentials.
3. The account owner should check and, if still valid, rotate/revoke any DOKU Secret Keys previously exposed in Git through the official DOKU dashboard. No rotation or history rewrite was performed.
4. After the verified backup criteria above are met, schedule the encrypted-payload cleanup separately.

## Validation

- PHP lint: **10 active DOKU/payment PHP files passed** (including changed PHP files).
- `tools/test-payment-config-load-order.php`: **passed**.
- `tools/test-doku-room-payment-helpers.php`: **passed**.
- `tools/test-room-payment-lifecycle.php`: **passed**.
- `tools/test-restaurant-payment-lifecycle.php`: **passed**.
- `git diff --check`: **passed**; Git emitted only the pre-existing `database.sql` LF/CRLF warning.
- `tools/test-restaurant-payment-isolated.php` was not run because it writes to a MariaDB fixture; database writes were outside the authorized backup criterion.
- No active database was read or modified during Stage 5.1. The previously recorded Sandbox database mode is from the Stage 4.4 read-only inspection.
